<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\PageAuditRun;
use App\Services\Audit\AuditGroups;
use App\Services\Audit\AuditHttpClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

class CheckAuditLinks implements ShouldQueue
{
    use Dispatchable, \Illuminate\Queue\InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(public int $runId) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('audit-links-'.$this->runId))->releaseAfter(10)->expireAfter(80)];
    }

    public function handle(AuditHttpClient $http, AuditGroups $groups): void
    {
        $run = PageAuditRun::with('pages')->find($this->runId);
        if (! $run || in_array($run->status, ['complete', 'partial', 'failed'])) {
            return;
        }
        $targets = $run->pages->flatMap(fn ($p) => array_column($p->data['links'] ?? [], 'url'))->unique()->take(500)->values();
        $links = $run->links ?? [];
        $target = $targets->first(fn ($url) => ! isset($links[$url]));
        if ($target !== null) {
            try {
                $response = $http->fetch($target, $run->domain->rootUrl());
                $status = $response['response']->getStatusCode();
                $links[$target] = ['status' => $status, 'chain' => $response['chain'], 'error' => $status >= 400 && ! in_array($status, [404, 410]) ? 'HTTP '.$status : null];
            } catch (\Throwable $e) {
                $links[$target] = ['status' => null, 'chain' => [], 'error' => mb_substr($e->getMessage(), 0, 200)];
            }
            $run->update(['links' => $links]);
            self::dispatch($run->id)->delay(now()->addSeconds(max(0, (int) ceil(config('seo.serp.request_delay_ms', 1000) / 1000))));

            return;
        }
        $successful = $run->pages->filter(fn ($p) => $p->data && ! $p->error)->count();
        $partial = $successful < $run->pages->count() || collect($links)->contains(fn ($l) => $l['error'] !== null);
        $run->update(['groups' => $groups->build($run), 'status' => $successful === 0 ? 'failed' : ($partial ? 'partial' : 'complete'), 'completed_at' => now()]);
    }

    public function failed(?\Throwable $e): void
    {
        PageAuditRun::whereKey($this->runId)->update(['status' => 'failed', 'error' => 'Queue job failed']);
    }
}
