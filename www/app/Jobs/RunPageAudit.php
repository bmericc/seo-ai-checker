<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\PageAuditRun;
use App\Services\Audit\AuditChanges;
use App\Services\Audit\AuditHttpClient;
use App\Services\Audit\PageEvidence;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;

/** One page per job keeps the work below the normal worker timeout. */
class RunPageAudit implements ShouldQueue
{
    use Dispatchable, \Illuminate\Queue\InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(public int $runId) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('page-audit-'.$this->runId))->releaseAfter(10)->expireAfter(80)];
    }

    public function handle(AuditHttpClient $http, PageEvidence $analyzer, AuditChanges $changes): void
    {
        $run = PageAuditRun::find($this->runId);
        if (! $run || in_array($run->status, ['complete', 'partial', 'failed'])) {
            return;
        }
        $run->update(['status' => 'running']);
        $page = $run->pages()->whereNull('checked_at')->orderBy('id')->first();
        if (! $page) {
            CheckAuditLinks::dispatch($run->id);

            return;
        }
        try {
            $fetched = $http->fetch($page->url, $run->domain->rootUrl());
            $response = $fetched['response'];
            if ($response->getStatusCode() !== 200) {
                throw new \RuntimeException('HTTP '.$response->getStatusCode());
            }
            if (! str_contains(strtolower($response->getHeaderLine('Content-Type')), 'html')) {
                throw new \RuntimeException('Not HTML');
            }
            $data = $analyzer->analyze($fetched['url'], (string) $response->getBody(), $run->domain->rootUrl(), $response->getHeaderLine('X-Robots-Tag'), $page->url === $run->domain->rootUrl());
            $data['redirects'] = $fetched['chain'];
            DB::transaction(function () use ($page, $data, $changes) {
                $page->update(['data' => $data, 'checked_at' => now(), 'error' => null]);
                $changes->record($page);
            });
        } catch (\Throwable $e) {
            $page->update(['error' => mb_substr($e->getMessage(), 0, 500), 'checked_at' => now()]);
        }
        self::dispatch($run->id)->delay(now()->addSeconds(max(0, (int) ceil(config('seo.serp.request_delay_ms', 1000) / 1000))));
    }

    public function failed(?\Throwable $e): void
    {
        PageAuditRun::whereKey($this->runId)->update(['status' => 'failed', 'error' => 'Queue job failed']);
    }
}
