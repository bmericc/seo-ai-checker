<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Jobs\RunPageAudit;
use App\Models\Domain;
use App\Models\PageAuditRun;
use Illuminate\Support\Facades\DB;

final class AuditRunner
{
    public function start(Domain $domain, bool $site = false): PageAuditRun
    {
        $run = DB::transaction(function () use ($domain, $site) {
            Domain::whereKey($domain->id)->lockForUpdate()->firstOrFail();
            $existing = $domain->auditRuns()->whereIn('status', ['queued', 'running'])->where('created_at', '>', now()->subHours(12))->first();
            if ($existing) {
                return $existing;
            }
            $domain->auditRuns()->whereIn('status', ['queued', 'running'])->update(['status' => 'failed', 'error' => 'Audit expired']);
            $root = $domain->rootUrl();
            $sitemap = $domain->sitemapUrls()->whereNull('removed_at')->pluck('url')->all();
            $urls = array_values(array_unique(array_filter(array_map(fn ($url) => PageEvidence::url($url, $root), $sitemap), fn ($url) => $url && parse_url($url, PHP_URL_HOST) === parse_url($root, PHP_URL_HOST))));
            usort($urls, fn ($a, $b) => [substr_count(parse_url($a, PHP_URL_PATH) ?: '/', '/'), $a] <=> [substr_count(parse_url($b, PHP_URL_PATH) ?: '/', '/'), $b]);
            $selected = array_values(array_unique([$root, ...($site ? array_slice(array_values(array_diff($urls, [$root])), 0, 100) : [])]));
            $run = $domain->auditRuns()->create(['version' => PageEvidence::VERSION, 'total_urls' => count(array_unique([$root, ...$urls]))]);
            foreach ($selected as $url) {
                $run->pages()->create(['url' => $url, 'url_hash' => hash('sha256', $url), 'in_sitemap' => in_array($url, $urls)]);
            }

            return $run;
        });
        if ($run->wasRecentlyCreated) {
            RunPageAudit::dispatch($run->id);
        }

        return $run;
    }
}
