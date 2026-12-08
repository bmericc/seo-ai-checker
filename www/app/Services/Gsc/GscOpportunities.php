<?php

declare(strict_types=1);

namespace App\Services\Gsc;

use GuzzleHttp\Client;

final class GscOpportunities
{
    public function __construct(private Client $client) {}

    public function fetch(string $root, ?string $token): array
    {
        if (! $token) {
            return ['status' => 'disconnected', 'data' => []];
        }
        try {
            $headers = ['Authorization' => 'Bearer '.$token];
            $sites = $this->request('GET', 'https://www.googleapis.com/webmasters/v3/sites', ['headers' => $headers]);
            $host = parse_url($root, PHP_URL_HOST);
            $candidates = ['sc-domain:'.$host, 'https://'.$host.'/', 'http://'.$host.'/'];
            $property = null;
            foreach ($candidates as $candidate) {
                foreach ($sites['siteEntry'] ?? [] as $site) {
                    if (($site['siteUrl'] ?? '') === $candidate && ($site['permissionLevel'] ?? '') !== 'siteUnverifiedUser') {
                        $property = $candidate;
                        break 2;
                    }
                }
            }
            if (! $property) {
                $domainProperties = array_values(array_filter($sites['siteEntry'] ?? [], function ($site) use ($host) {
                    $name = $site['siteUrl'] ?? '';
                    $parent = substr($name, 10);

                    return str_starts_with($name, 'sc-domain:') && $parent !== ''
                        && str_ends_with($host, '.'.$parent) && ($site['permissionLevel'] ?? '') !== 'siteUnverifiedUser';
                }));
                usort($domainProperties, fn ($a, $b) => strlen($b['siteUrl']) <=> strlen($a['siteUrl']));
                $property = $domainProperties[0]['siteUrl'] ?? null;
            }
            if (! $property) {
                return ['status' => 'unverified', 'data' => []];
            }
            // Search Console dates use Pacific time; final data may lag by several days.
            $end = now('America/Los_Angeles')->startOfDay()->subDays(3);
            $start = $end->copy()->subDays(27);
            $previousEnd = $start->copy()->subDay();
            $previousStart = $previousEnd->copy()->subDays(27);
            $endpoint = 'https://www.googleapis.com/webmasters/v3/sites/'.rawurlencode($property).'/searchAnalytics/query';
            $query = function ($from, $to, array $dimensions) use ($endpoint, $headers, $host) {
                return $this->request('POST', $endpoint, ['headers' => $headers, 'json' => [
                    'startDate' => $from->toDateString(), 'endDate' => $to->toDateString(), 'dimensions' => $dimensions,
                    'type' => 'web', 'dataState' => 'final', 'rowLimit' => 25000,
                    'dimensionFilterGroups' => [['filters' => [['dimension' => 'page', 'operator' => 'includingRegex', 'expression' => '^https?://'.preg_quote($host, '~').'/']]]],
                ]])['rows'] ?? [];
            };
            $current = $query($start, $end, ['page']);
            $previous = $query($previousStart, $previousEnd, ['page']);
            $queries = $query($start, $end, ['query', 'page']);

            return ['status' => $current ? 'ready' : 'insufficient', 'data' => [
                'property' => $property, 'start' => $start->toDateString(), 'end' => $end->toDateString(),
                'previous_start' => $previousStart->toDateString(), 'previous_end' => $previousEnd->toDateString(),
                'row_counts' => ['current' => count($current), 'previous' => count($previous), 'queries' => count($queries)],
                'limited' => max(count($current), count($previous), count($queries)) >= 25000,
                'items' => $this->evaluate($current, $previous, $queries),
            ]];
        } catch (\Throwable $e) {
            return ['status' => 'error', 'data' => ['error' => 'Search Console request failed']];
        }
    }

    private function request(string $method, string $url, array $options): array
    {
        $response = $this->client->request($method, $url, [...$options, 'timeout' => 8, 'connect_timeout' => 4, 'allow_redirects' => false]);
        if ($response->getStatusCode() !== 200) {
            throw new \RuntimeException('GSC HTTP '.$response->getStatusCode());
        }

        return json_decode((string) $response->getBody(), true, 64, JSON_THROW_ON_ERROR);
    }

    public function evaluate(array $current, array $previous, array $queries = []): array
    {
        $before = collect($previous)->keyBy(fn ($r) => $r['keys'][0]);
        $items = [];
        foreach ($current as $row) {
            $url = $row['keys'][0];
            $impressions = (int) $row['impressions'];
            $position = (float) $row['position'];
            $clicks = (int) $row['clicks'];
            $base = ['url' => $url, 'impressions' => $impressions, 'position' => $position, 'clicks' => $clicks, 'ctr' => (float) $row['ctr']];
            if ($impressions >= 100 && $position >= 4 && $position <= 15) {
                $items[] = [...$base, 'type' => 'growth', 'priority' => $impressions];
            }
            if ($impressions >= 100 && $position >= 1 && $position <= 10 && $row['ctr'] < 0.02) {
                $items[] = [...$base, 'type' => 'ctr', 'priority' => $impressions];
            }
            $old = (int) ($before[$url]['clicks'] ?? 0);
            $loss = $old - $clicks;
            if ($old >= 20 && $loss >= 10 && $loss / $old >= 0.2) {
                $items[] = [...$base, 'type' => 'decline', 'previous_clicks' => $old, 'loss_pct' => round($loss / $old * 100, 1), 'priority' => $loss * 100];
            }
        }
        // Missing rows are not zero clicks: API coverage is not exhaustive.
        foreach (collect($queries)->groupBy(fn ($r) => $r['keys'][0]) as $query => $rows) {
            $urls = $rows->pluck('keys.1')->unique()->values()->all();
            if (count($urls) > 1) {
                $items[] = ['type' => 'overlap', 'query' => $query, 'url' => $urls[0], 'urls' => $urls, 'priority' => 0];
            }
        }
        usort($items, fn ($a, $b) => [$b['priority'], $a['url'], $a['type']] <=> [$a['priority'], $b['url'], $b['type']]);

        return $items;
    }
}
