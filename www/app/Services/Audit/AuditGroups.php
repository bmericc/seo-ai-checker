<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Models\PageAuditRun;

final class AuditGroups
{
    public function build(PageAuditRun $run): array
    {
        $pages = $run->pages->filter(fn ($p) => $p->data && ! $p->error);
        $active = $run->domain->sitemapUrls()->whereNull('removed_at')->pluck('url')->all();
        $pages = $pages->filter(fn ($p) => ! $p->in_sitemap || in_array($p->url, $active));
        $groups = [];
        foreach (['title', 'description'] as $field) {
            foreach ($pages->filter(fn ($p) => ! empty($p->data[$field]))->groupBy(fn ($p) => mb_strtolower(trim($p->data[$field]))) as $value => $matches) {
                if ($matches->count() > 1) {
                    $groups[] = ['rule' => 'duplicate_'.$field, 'severity' => 'medium', 'evidence' => $value, 'urls' => $matches->pluck('url')->all()];
                }
            }
        }
        foreach (['noindex', 'canonical_different'] as $rule) {
            $matches = $pages->filter(fn ($p) => ($rule !== 'noindex' || $p->in_sitemap) && in_array($rule, array_column($p->data['findings'], 'rule')));
            if ($matches->isNotEmpty()) {
                $groups[] = ['rule' => $rule, 'severity' => $rule === 'noindex' ? 'high' : 'medium', 'urls' => $matches->pluck('url')->all()];
            }
        }
        $incoming = $pages->flatMap(fn ($p) => array_values(array_diff(array_column($p->data['links'], 'url'), [$p->url])))->unique();
        $unlinked = $pages->filter(fn ($p) => $p->in_sitemap && $p->data['page_type'] !== 'homepage' && ! $incoming->contains($p->url));
        if ($unlinked->isNotEmpty()) {
            $groups[] = ['rule' => 'unlinked', 'severity' => 'low', 'urls' => $unlinked->pluck('url')->all()];
        }
        foreach ($run->links ?? [] as $target => $result) {
            $rule = in_array($result['status'], [404, 410], true) ? 'broken_link' : (count($result['chain']) > 1 ? 'redirect_chain' : null);
            if (! $rule) {
                continue;
            }
            $sources = $pages->filter(fn ($p) => in_array($target, array_column($p->data['links'], 'url')))->pluck('url')->all();
            if ($sources) {
                $groups[] = ['rule' => $rule, 'severity' => $rule === 'broken_link' ? 'high' : 'medium', 'evidence' => $target, 'urls' => $sources];
            }
        }
        $order = ['high' => 0, 'medium' => 1, 'low' => 2];
        usort($groups, fn ($a, $b) => [$order[$a['severity']], -count($a['urls']), $a['rule']] <=> [$order[$b['severity']], -count($b['urls']), $b['rule']]);

        return $groups;
    }
}
