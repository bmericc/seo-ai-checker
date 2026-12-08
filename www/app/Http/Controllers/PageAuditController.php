<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\RefreshGscOpportunities;
use App\Models\Domain;
use App\Models\PageAuditResult;
use App\Services\Audit\AuditRunner;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class PageAuditController extends Controller
{
    public function show(Request $request, Domain $domain)
    {
        $this->ensureCanAccessDomain($request, $domain);
        $run = $domain->auditRuns()->latest('id')->first();
        $page = null;
        if ($request->filled('page')) {
            $page = PageAuditResult::whereHas('run', fn ($q) => $q->where('domain_id', $domain->id))->findOrFail($request->integer('page'));
            $run = $page->run;
        }
        $page ??= $run?->pages()->orderBy('id')->first();
        $snapshot = $domain->opportunitySnapshots()->latest('id')->first();
        $items = collect($snapshot?->data['items'] ?? []);
        $number = max(1, $request->integer('opportunity_page', 1));
        $opportunities = new LengthAwarePaginator($items->forPage($number, 50)->values(), $items->count(), 50, $number, [
            'path' => route('domains.audit', $domain), 'pageName' => 'opportunity_page', 'fragment' => 'opportunities',
        ]);
        $pageLinks = $domain->auditRuns()->latest('id')->first()?->pages()->get()->keyBy('url_hash') ?? collect();

        return view('domains.audit', [
            'domain' => $domain, 'run' => $run, 'page' => $page, 'canEdit' => $domain->canBeEditedBy($request->user()),
            'snapshot' => $snapshot, 'opportunities' => $opportunities, 'pageLinks' => $pageLinks,
            'events' => $domain->auditEvents()->latest('id')->limit(100)->get(),
        ]);
    }

    public function start(Request $request, Domain $domain, AuditRunner $runner)
    {
        $this->ensureCanEditDomain($request, $domain);
        $request->validate(['scope' => 'required|in:home,site']);
        $runner->start($domain, $request->input('scope') === 'site');

        return redirect()->route('domains.audit', $domain)->with('flash', ['type' => 'success', 'message' => __('audit.queued')]);
    }

    public function refresh(Request $request, Domain $domain)
    {
        $this->ensureCanEditDomain($request, $domain);
        RefreshGscOpportunities::dispatch($domain->id);

        return redirect()->to(route('domains.audit', $domain).'#opportunities')->with('flash',['type' => 'success', 'message' => __('audit.queued')]);
    }
}
