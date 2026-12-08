<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Services\OnPage\OnPageSeoAnalyzer;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Symfony\Component\DomCrawler\Crawler;

final class PageEvidence
{
    public const VERSION = 1;

    public function __construct(private OnPageSeoAnalyzer $analyzer) {}

    public static function url(string $href, string $base): ?string
    {
        try {
            $uri = UriResolver::resolve(new Uri($base), new Uri(trim($href)))->withFragment('');
            if (! in_array($uri->getScheme(), ['http', 'https'], true) || ! $uri->getHost() || $uri->getUserInfo() !== '') {
                return null;
            }

            return (string) $uri->withPath($uri->getPath() ?: '/');
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    public function analyze(string $url, string $html, string $root, string $robotsHeader = '', bool $isHomepage = false): array
    {
        $result = $this->analyzer->analyzeHtml($url, $html);
        $dom = new Crawler($html, $url);
        $types = $result->schemaTypes;
        $type = ($isHomepage || rtrim($url, '/') === rtrim($root, '/')) ? 'homepage'
            : (array_intersect($types, ['Article', 'BlogPosting', 'NewsArticle']) ? 'article' : (in_array('Product', $types) ? 'product' : 'general'));
        $headings = $dom->filter('h1,h2,h3,h4,h5,h6')->each(fn (Crawler $n) => ['level' => (int) substr($n->nodeName(), 1), 'text' => mb_substr(trim($n->text('')), 0, 500)]);
        $images = $dom->filter('img')->each(fn (Crawler $n) => ['src' => self::url($n->attr('src') ?? '', $url), 'missing_alt' => $n->attr('alt') === null, 'html' => mb_substr($n->outerHtml(), 0, 800)]);
        $links = [];
        foreach ($dom->filter('a[href]') as $node) {
            $href = trim($node->getAttribute('href'));
            if ($href === '' || str_starts_with($href, '#')) {
                continue;
            }
            $target = self::url($href, $url);
            if ($target && parse_url($target, PHP_URL_HOST) === parse_url($root, PHP_URL_HOST)) {
                $links[] = ['url' => $target, 'text' => mb_substr(trim($node->textContent), 0, 200)];
            }
        }
        $jsonErrors = [];
        $nodes = [];
        foreach ($dom->filter('script[type="application/ld+json"]') as $node) {
            try {
                $decoded = json_decode($node->textContent, true, 64, JSON_THROW_ON_ERROR);
            } catch (\JsonException $e) {
                $jsonErrors[] = $e->getMessage();

                continue;
            }
            if (! is_array($decoded)) {
                $jsonErrors[] = 'Expected an object or array';

                continue;
            }
            $walk = function (array $value) use (&$walk, &$nodes) {
                if (isset($value['@type'])) {
                    $nodes[] = $value;
                }
                foreach ($value as $child) {
                    if (is_array($child)) {
                        $walk($child);
                    }
                }
            };
            $walk($decoded);
        }
        // Work on a separate DOM: never mutate evidence or the legacy analyzer's input.
        $content = new Crawler($html);
        foreach ($content->filter('script,style,nav,header,footer,aside,noscript,template') as $node) {
            $node->parentNode?->removeChild($node);
        }
        foreach ($content->filter('h1,h2,h3,h4,h5,h6,p,li,div,section,br,td,th') as $block) {
            $block->appendChild($block->ownerDocument->createTextNode(' '));
        }
        $main = $content->filter('main, [role="main"]');
        $hasMain = $main->count() > 0;
        $text = $hasMain ? $main->first()->text('') : ($content->filter('body')->count() ? $content->filter('body')->text('') : '');
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        $findings = [];
        $add = function (string $rule, string $severity, mixed $evidence, string $kind = 'issue') use (&$findings) {
            $findings[] = compact('rule', 'severity', 'evidence', 'kind');
        };
        if (! $result->title) {
            $add('title_missing', 'high', '<title>');
        } elseif ($result->titleLength() > 60) {
            $add('title_length', 'low', $result->title, 'suggestion');
        }
        if (! $result->metaDescription) {
            $add('description_missing', 'medium', 'meta[name="description"]');
        }
        if (! $result->canonical) {
            $add('canonical_missing', 'medium', 'link[rel="canonical"]');
        } elseif (self::url($result->canonical, $url) !== self::url($url, $url)) {
            $add('canonical_different', 'medium', $result->canonical, 'review');
        }
        $robots = trim(($result->metaRobots ?? '').' '.$robotsHeader);
        if (preg_match('/\b(noindex|none)\b/i', $robots)) {
            $add('noindex', 'high', $robots);
        }
        if (! $result->h1s) {
            $add('h1_missing', 'medium', 'h1');
        }
        if ($result->headingHierarchySkip) {
            $add('heading_skip', 'low', array_slice($headings, 0, 30));
        }
        $missingAlt = array_values(array_filter($images, fn ($i) => $i['missing_alt']));
        if ($missingAlt) {
            $add('image_alt', 'medium', array_slice($missingAlt, 0, 10));
        }
        if (count(array_filter($result->ogTags)) < count($result->ogTags)) {
            $add('social_tags', 'low', array_keys(array_filter($result->ogTags, fn ($v) => ! $v)), 'suggestion');
        }
        if ($jsonErrors) {
            $add('schema_json', 'medium', $jsonErrors);
        }
        if ($result->hreflangIssues) {
            $add('hreflang', 'medium', $result->hreflangTags, 'review');
        }
        if ($type === 'homepage') {
            foreach (['Organization', 'WebSite'] as $schemaType) {
                $matching = array_values(array_filter($nodes, fn ($n) => in_array($schemaType, (array) $n['@type'])));
                $missing = ! $matching ? ['@type' => $schemaType] : array_values(array_filter(['name', 'url'], fn ($key) => ! is_string($matching[0][$key] ?? null) || trim($matching[0][$key]) === ''));
                if ($missing) {
                    $add('schema_'.strtolower($schemaType), 'low', $missing, 'suggestion');
                } elseif (self::url((string) $matching[0]['url'], $root) !== self::url($root, $root)) {
                    $add('schema_'.strtolower($schemaType).'_url', 'low', ['type' => $schemaType, 'url' => $matching[0]['url']], 'review');
                }
            }
            if (! $result->aboutPageLinked) {
                $add('about_link', 'low', 'a[href]', 'suggestion');
            }
            if (! $result->contactPageLinked) {
                $add('contact_link', 'low', 'a[href]', 'suggestion');
            }
        }
        if ($type === 'article') {
            if (! $result->authorDetected) {
                $add('article_author', 'low', 'author', 'suggestion');
            }
            if (! $result->publishedDateDetected) {
                $add('article_date', 'low', 'datePublished', 'suggestion');
            }
        }
        $ambiguous = array_values(array_filter($links, fn ($l) => in_array(mb_strtolower($l['text']), ['', 'click here', 'read more', 'tıklayın', 'devamı'])));
        if ($ambiguous) {
            $add('link_text', 'low', array_slice($ambiguous, 0, 10), 'suggestion');
        }
        $order = ['high' => 0, 'medium' => 1, 'low' => 2];
        usort($findings, fn ($a, $b) => [$order[$a['severity']], $a['rule']] <=> [$order[$b['severity']], $b['rule']]);

        return ['version' => self::VERSION, 'page_type' => $type, 'title' => $result->title, 'description' => $result->metaDescription,
            'canonical' => $result->canonical, 'robots' => $robots, 'headings' => array_slice($headings, 0, 200),
            'word_count' => $text === '' ? 0 : count(preg_split('/\s+/u', $text)), 'content_preview' => mb_substr($text, 0, 1500),
            'content_extraction' => $hasMain ? 'main' : 'fallback', 'schema_types' => $types, 'schema_errors' => $jsonErrors,
            'findings' => $findings, 'links' => array_slice($links, 0, 2000), 'links_truncated' => count($links) > 2000,
            'image_count' => count($images), 'images_missing_alt' => count($missingAlt)];
    }

    public static function present(array $finding): array
    {
        return [...$finding, 'title' => __('audit.rules.'.$finding['rule'].'.title'),
            'description' => __('audit.rules.'.$finding['rule'].'.description'), 'fix' => __('audit.rules.'.$finding['rule'].'.fix')];
    }
}
