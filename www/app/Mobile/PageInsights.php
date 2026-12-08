<?php

declare(strict_types=1);

namespace App\Mobile;

use App\Models\Domain;
use App\Services\Audit\PageEvidence;

final class PageInsights
{
    public static function pages(Domain $domain): array
    {
        $url = route('domains.audit', $domain);
        $run = $domain->auditRuns()->latest('id')->first();
        $page = $run?->pages()->orderBy('id')->first();
        $sections = [['type' => 'notice', 'title' => __('audit.title'), 'data' => ['level' => 'info', 'text' => $run ? __('audit.status_'.$run->status).' · '.$run->created_at->toIso8601String() : __('audit.empty')], 'web_url' => $url]];
        if ($page?->data && ! $page->error) {
            $sections[] = ['type' => 'issues', 'title' => __('audit.priorities'), 'data' => ['items' => array_map(function ($f) {
                $f = PageEvidence::present($f);

                return array_intersect_key($f, array_flip(['severity', 'title', 'description', 'fix']));
            }, array_slice($page->data['findings'], 0, 3)), 'more' => max(0, count($page->data['findings']) - 3)], 'web_url' => $url];
        }
        if (in_array($run?->status, ['complete', 'partial'])) {
            $sections[] = ['type' => 'table', 'title' => __('audit.groups'), 'data' => [
                'rows' => array_map(fn ($g) => ['title' => __('audit.rules.'.$g['rule'].'.title'), 'value' => (string) count($g['urls'])], array_slice($run->groups ?? [], 0, 5)),
                'more_label' => __('audit.details'), 'caption' => __('audit.limits')], 'web_url' => $url.'#groups'];
        }

        return $sections;
    }

    public static function opportunities(Domain $domain): array
    {
        $snapshot = $domain->opportunitySnapshots()->latest('id')->first();
        $url = route('domains.audit', $domain).'#opportunities';
        $sections = [['type' => 'notice', 'title' => __('audit.opportunities'), 'data' => ['level' => 'info', 'text' => __('audit.status_'.($snapshot?->status ?? 'pending')).' '.__('audit.heuristic')], 'web_url' => $url]];
        if ($snapshot?->status === 'ready') {
            $sections[] = ['type' => 'table', 'title' => __('audit.opportunities'), 'data' => [
                'rows' => array_map(fn ($i) => ['title' => __('audit.'.$i['type']), 'subtitle' => $i['url'], 'value' => isset($i['impressions']) ? (string) $i['impressions'] : ''], array_slice($snapshot->data['items'], 0, 5)),
                'total' => count($snapshot->data['items']), 'more_label' => __('audit.details'),
                'caption' => $snapshot->data['start'].' – '.$snapshot->data['end']], 'web_url' => $url];
        }

        return $sections;
    }
}
