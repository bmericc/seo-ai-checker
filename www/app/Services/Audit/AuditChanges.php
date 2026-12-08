<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Models\Domain;
use App\Models\PageAuditEvent;
use App\Models\PageAuditResult;

final class AuditChanges
{
    public function record(PageAuditResult $page): void
    {
        if (! $page->data || $page->error) {
            return;
        }
        $previous = PageAuditResult::where('url_hash', $page->url_hash)->where('id', '<', $page->id)->whereNotNull('data')->whereNull('error')
            ->whereHas('run', fn ($q) => $q->where('domain_id', $page->run->domain_id)->where('version', $page->run->version))->latest('id')->first();
        if (! $previous) {
            return;
        }
        $before = collect($previous->data['findings'])->keyBy('rule');
        $after = collect($page->data['findings'])->keyBy('rule');
        foreach (['new' => $after->diffKeys($before), 'resolved' => $before->diffKeys($after)] as $direction => $findings) {
            foreach ($findings as $rule => $finding) {
                $this->save($page, $rule, $direction, $finding['severity'], ['url' => $page->url]);
            }
        }
        foreach (['title', 'canonical', 'robots'] as $field) {
            if (($previous->data[$field] ?? null) !== ($page->data[$field] ?? null)) {
                $this->save($page, 'changed_'.$field, 'changed', 'medium', [
                    'url' => $page->url, 'before' => $previous->data[$field] ?? null, 'after' => $page->data[$field] ?? null]);
            }
        }
    }

    private function save(PageAuditResult $page, string $rule, string $direction, string $severity, array $data): void
    {
        PageAuditEvent::firstOrCreate(['page_audit_result_id' => $page->id, 'rule' => $rule, 'direction' => $direction],
            ['domain_id' => $page->run->domain_id, 'severity' => $severity, 'data' => $data]);
    }

    public static function title(PageAuditEvent $event): string
    {
        return __('audit.event_'.$event->direction).': '.__('audit.rules.'.$event->rule.'.title');
    }

    public static function feed(Domain $domain, int $days): array
    {
        return $domain->auditEvents()->where('created_at', '>=', now()->subDays($days))->latest('id')->limit(100)->get()->map(fn ($e) => [
            'direction' => $e->direction === 'new' ? 'loss' : ($e->direction === 'resolved' ? 'gain' : 'neutral'),
            'impact' => $e->severity === 'high' ? 90 : 40, 'title' => self::title($e), 'domain_id' => $domain->id, 'domain' => $domain->domain,
            'source' => __('audit.title'), 'at' => $e->created_at->toIso8601String(),
            'web_url' => route('domains.audit', ['domain' => $domain, 'page' => $e->page_audit_result_id]),
        ])->all();
    }
}
