@extends('layout')
@section('title', __('audit.title').' — '.$domain->domain)
@section('page-title', __('audit.title'))
@section('page-pretitle')
<a href="{{ route('domains.show', $domain) }}">{{ $domain->domain }}</a>
@endsection
@section('page-actions')
@if($canEdit)
<form method="post" action="{{ route('domains.audit.start', $domain) }}" class="d-flex flex-wrap gap-2">@csrf
<button class="btn btn-primary" name="scope" value="home">{{ __('audit.home') }}</button>
<button class="btn btn-outline-primary" name="scope" value="site">{{ __('audit.site') }}</button>
</form>
@endif
@endsection
@section('content')
<div class="row g-3">
<div class="col-12"><nav class="d-flex flex-wrap gap-3" aria-label="{{ __('audit.title') }}">
<a href="#analysis">{{ __('audit.title') }}</a><a href="#groups">{{ __('audit.groups') }}</a><a href="#opportunities">{{ __('audit.opportunities') }}</a><a href="#history">{{ __('audit.history') }}</a>
</nav></div>
<div class="col-12" id="analysis"><div class="card"><div class="card-body">
<h2 class="card-title">{{ __('audit.title') }}</h2>
@if(!$run)<p>{{ __('audit.empty') }}</p>@else
<p><span class="badge bg-blue-lt">{{ __('audit.status_'.$run->status) }}</span> · {{ $run->created_at->format('Y-m-d H:i') }}</p>
<p>{{ __('audit.coverage',['checked'=>$run->pages()->whereNotNull('checked_at')->count(),'selected'=>$run->pages()->count(),'total'=>$run->total_urls]) }}</p>
@if($run->error)<p class="text-danger">{{ __('audit.failed') }}: {{ $run->error }}</p>@endif
<details><summary>{{ __('audit.pages') }}</summary><ul class="mt-2">
@foreach($run->pages as $entry)<li style="overflow-wrap:anywhere"><a href="{{ route('domains.audit',['domain'=>$domain,'page'=>$entry->id]) }}">{{ $entry->url }}</a> @if($entry->error) — {{ __('audit.failed') }} @endif</li>@endforeach
</ul></details>
@endif
<p class="text-secondary mt-3">{{ __('audit.extraction') }}</p>
</div></div></div>
@if($page)
<div class="col-12"><div class="card"><div class="card-body">
<h2 class="card-title" style="overflow-wrap:anywhere">{{ $page->url }}</h2>
@if($page->error)<p class="text-danger">{{ __('audit.failed') }}: {{ $page->error }}</p>
@elseif(!$page->data)<p>{{ __('audit.status_queued') }}</p>
@else
<p>{{ __('audit.'.$page->data['page_type']) }} · {{ __('audit.word_count') }}: {{ $page->data['word_count'] }} · {{ $page->checked_at?->format('Y-m-d H:i') }}</p>
<h3>{{ __('audit.priorities') }}</h3>
<ol>@foreach(array_slice($page->data['findings'],0,3) as $finding)<li><a href="#finding-{{ $finding['rule'] }}">{{ __('audit.rules.'.$finding['rule'].'.title') }}</a></li>@endforeach</ol>
@if(!$page->data['findings'])<p>{{ __('audit.no_findings') }}</p>@endif
<h3 class="mt-4">{{ __('audit.findings') }}</h3>
@foreach($page->data['findings'] as $finding)
<details id="finding-{{ $finding['rule'] }}" class="border rounded p-3 mb-2">
<summary><span class="badge bg-{{ $finding['severity']==='high'?'red':($finding['severity']==='medium'?'yellow':'blue') }}-lt">{{ __('audit.'.$finding['severity']) }}</span> {{ __('audit.rules.'.$finding['rule'].'.title') }} — {{ __('audit.'.$finding['kind']) }}</summary>
<p class="mt-3">{{ __('audit.rules.'.$finding['rule'].'.description') }}</p>
<p><strong>{{ __('audit.rules.'.$finding['rule'].'.fix') }}</strong></p>
<p>{{ __('audit.evidence') }}</p><pre style="white-space:pre-wrap;overflow-wrap:anywhere">{{ is_array($finding['evidence']) ? json_encode($finding['evidence'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) : $finding['evidence'] }}</pre>
</details>
@endforeach
<details class="mt-3"><summary>{{ __('audit.headings') }}</summary><ul class="list-unstyled mt-2">
@foreach($page->data['headings'] as $heading)<li style="padding-inline-start:{{ ($heading['level']-1)*12 }}px">H{{ $heading['level'] }} — {{ $heading['text'] }}</li>@endforeach
</ul></details>
<details class="mt-3"><summary>{{ __('audit.content') }}</summary><p class="mt-2">{{ $page->data['content_preview'] }}</p></details>
<details class="mt-3"><summary>{{ __('audit.schema') }}</summary><p class="mt-2">{{ implode(', ',$page->data['schema_types']) ?: '—' }}</p>@foreach($page->data['schema_errors'] as $error)<p>{{ $error }}</p>@endforeach</details>
@endif
</div></div></div>
@endif
<div class="col-12" id="groups"><div class="card"><div class="card-body">
<h2 class="card-title">{{ __('audit.groups') }}</h2><p class="text-secondary">{{ __('audit.limits') }}</p>
@if($run)
<p>{{ __('audit.link_coverage',['checked'=>count($run->links ?? []),'failed'=>collect($run->links ?? [])->filter(fn($link)=>$link['error']!==null)->count()]) }}</p>
@if(!in_array($run->status,['complete','partial']))<p>{{ __('audit.status_'.$run->status) }}</p>@else
@if($run->status==='partial')<p class="text-warning">{{ __('audit.status_partial') }}</p>@endif
@forelse($run->groups ?? [] as $group)
<details class="border rounded p-3 mb-2"><summary>{{ __('audit.rules.'.$group['rule'].'.title') }} · {{ count($group['urls']) }}</summary>
<p class="mt-2">{{ __('audit.rules.'.$group['rule'].'.fix') }}</p>
@if(isset($group['evidence']))<p style="overflow-wrap:anywhere">{{ $group['evidence'] }}</p>@endif
<ul>@foreach($group['urls'] as $url)<li style="overflow-wrap:anywhere">{{ $url }}</li>@endforeach</ul></details>
@empty<p>{{ __('audit.no_findings') }}</p>@endforelse
@endif
@endif
</div></div></div>
<div class="col-12" id="opportunities"><div class="card"><div class="card-body">
<h2 class="card-title">{{ __('audit.opportunities') }}</h2>
<p class="text-secondary">{{ __('audit.heuristic') }}</p><p class="text-secondary">{{ __('audit.criteria') }}</p>
@if($canEdit)<form method="post" action="{{ route('domains.opportunities.refresh',$domain) }}">@csrf<button class="btn btn-outline-primary">{{ __('audit.refresh') }}</button></form>@endif
<p class="mt-3">{{ __('audit.status_'.($snapshot?->status ?? 'pending')) }} @if($snapshot) · {{ $snapshot->created_at->format('Y-m-d H:i') }} @endif</p>
@if(isset($snapshot?->data['start']))
<p>{{ __('audit.period') }}: {{ $snapshot->data['start'] }} – {{ $snapshot->data['end'] }}<br>{{ __('audit.previous') }}: {{ $snapshot->data['previous_start'] }} – {{ $snapshot->data['previous_end'] }}</p>
<p>{{ __('audit.rows') }}: {{ implode(' / ', $snapshot->data['row_counts']) }}</p>
@endif
@foreach($opportunities as $item)
<details class="border rounded p-3 mb-2"><summary style="overflow-wrap:anywhere">{{ __('audit.'.$item['type']) }} — {{ $item['url'] }}</summary>
<dl class="row mt-3">
@foreach(['impressions','clicks','position','ctr','previous_clicks','loss_pct','query'] as $metric)
@if(isset($item[$metric]))<dt class="col-sm-4">{{ __('audit.metric_'.$metric) }}</dt><dd class="col-sm-8">{{ $metric==='ctr' ? round($item[$metric]*100,2).'%' : ($metric==='loss_pct' ? $item[$metric].'%' : $item[$metric]) }}</dd>@endif
@endforeach
</dl>
@if(isset($item['urls']))<ul>@foreach($item['urls'] as $url)<li style="overflow-wrap:anywhere">{{ $url }}</li>@endforeach</ul>@endif
@php($related=$pageLinks->get(hash('sha256',$item['url'])))
@if($related)<a href="{{ route('domains.audit',['domain'=>$domain,'page'=>$related->id]) }}">{{ __('audit.details') }}</a>@endif
</details>
@endforeach
{{ $opportunities->links('pagination::bootstrap-5') }}
</div></div></div>
<div class="col-12" id="history"><div class="card"><div class="card-body">
<h2 class="card-title">{{ __('audit.history') }}</h2>
@forelse($events as $event)<div class="border-bottom py-2"><a href="{{ route('domains.audit',['domain'=>$domain,'page'=>$event->page_audit_result_id]) }}">{{ \App\Services\Audit\AuditChanges::title($event) }}</a><p class="text-secondary mb-0" style="overflow-wrap:anywhere">{{ $event->data['url'] }} · {{ $event->created_at->format('Y-m-d H:i') }}</p>
@if($event->direction==='changed')<p>{{ $event->data['before'] ?? '—' }} → {{ $event->data['after'] ?? '—' }}</p>@endif</div>
@empty<p>{{ __('audit.no_history') }}</p>@endforelse
</div></div></div>
</div>
@endsection
