<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\RefreshGscOpportunities;
use App\Models\Domain;
use App\Models\PageAuditResult;
use Illuminate\Console\Command;

class RefreshPageInsights extends Command
{
    protected $signature = 'insights:refresh';

    protected $description = 'Refresh GSC opportunities and retain 90 days of page insights';

    public function handle(): int
    {
        Domain::chunkById(100, function ($domains) {
            foreach ($domains as $domain) {
                RefreshGscOpportunities::dispatch($domain->id);
                // Preserve the latest successful run and latest attempt even when older than 90 days.
                $latestPages = PageAuditResult::selectRaw('MAX(id)')->whereHas('run', fn ($q) => $q->where('domain_id', $domain->id))->whereNotNull('data')->whereNull('error')->groupBy('url_hash');
                $keep = PageAuditResult::whereIn('id', $latestPages)->pluck('page_audit_run_id')->push($domain->auditRuns()->latest('id')->value('id'))->filter()->unique()->all();
                $domain->auditRuns()->where('created_at', '<', now()->subDays(90))->whereNotIn('id', $keep)->delete();
                $domain->auditEvents()->where('created_at', '<', now()->subDays(90))->delete();
                $snapshot = $domain->opportunitySnapshots()->latest('id')->value('id');
                $domain->opportunitySnapshots()->where('created_at', '<', now()->subDays(90))->where('id', '!=', $snapshot)->delete();
            }
        });

        return self::SUCCESS;
    }
}
