<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Domain;
use App\Services\Google\GoogleTokenService;
use App\Services\Gsc\GscOpportunities;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

class RefreshGscOpportunities implements ShouldQueue
{
    use Dispatchable, \Illuminate\Queue\InteractsWithQueue, Queueable;

    public int $tries = 2;

    public int $timeout = 80;

    public function __construct(public int $domainId) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('gsc-opportunities-'.$this->domainId))->releaseAfter(20)->expireAfter(85)];
    }

    public function handle(GscOpportunities $gsc, GoogleTokenService $tokens): void
    {
        $domain = Domain::find($this->domainId);
        if (! $domain) {
            return;
        }
        if ($domain->opportunitySnapshots()->whereIn('status', ['ready', 'insufficient'])->where('created_at', '>', now()->subHours(20))->exists()) {
            return;
        }
        $result = $gsc->fetch($domain->rootUrl(), $tokens->getValidAccessToken($domain->user));
        $domain->opportunitySnapshots()->create($result);
    }
}
