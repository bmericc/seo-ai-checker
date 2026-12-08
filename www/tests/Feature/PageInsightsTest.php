<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\CheckAuditLinks;
use App\Jobs\RunPageAudit;
use App\Models\Domain;
use App\Models\PageAuditResult;
use App\Models\User;
use App\Services\Audit\AuditChanges;
use App\Services\Audit\AuditGroups;
use App\Services\Audit\AuditHttpClient;
use App\Services\Audit\AuditRunner;
use App\Services\Audit\PageEvidence;
use App\Services\Gsc\GscOpportunities;
use App\Services\Report\WeeklySeoReportBuilder;
use Carbon\Carbon;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\TestCase;

class PageInsightsTest extends TestCase
{
    use RefreshDatabase;

    private function domain(): Domain
    {
        return Domain::create(['domain' => 'example.com', 'user_id' => User::factory()->create(['approved_at' => now()])->id]);
    }

    private function data(string $html = '<title>Example</title><h1>Example</h1>'): array
    {
        return app(PageEvidence::class)->analyze('https://example.com/', '<html><body>'.$html.'</body></html>', 'https://example.com/');
    }

    private function page(Domain $d, array $data, int $version = 1): PageAuditResult
    {
        return $d->auditRuns()->create(['version' => $version, 'status' => 'complete'])->pages()->create(['url' => 'https://example.com/', 'url_hash' => hash('sha256', 'https://example.com/'), 'data' => $data, 'checked_at' => now()]);
    }

    public function test_homepage_context_content_and_evidence(): void
    {
        $data = $this->data('<nav>navigation words</nav><main><h1>Actual content</h1><h3>Skipped</h3><img src="/a.png"><img src="/decorative.png" alt=""><script>tracking()</script></main><footer>footer words</footer>');
        $this->assertSame('homepage', $data['page_type']);
        $this->assertSame(3, $data['word_count']);
        $this->assertSame(1, $data['images_missing_alt']);
        $rules = array_column($data['findings'], 'rule');
        $this->assertContains('heading_skip', $rules);
        $this->assertNotContains('article_author', $rules);
        $this->assertNotContains('article_date', $rules);
        $this->assertStringNotContainsString('tracking', $data['content_preview']);
        $this->assertStringContainsString('a.png', collect($data['findings'])->firstWhere('rule', 'image_alt')['evidence'][0]['html']);
    }

    public function test_article_schema_invalid_json_and_header_noindex(): void
    {
        $data = app(PageEvidence::class)->analyze('https://example.com/article', '<script type="application/ld+json">{"@type":"Article"}</script><script type="application/ld+json">{broken</script>', 'https://example.com/', 'noindex');
        $this->assertSame('article', $data['page_type']);
        $rules = array_column($data['findings'], 'rule');
        foreach (['article_author', 'article_date', 'schema_json', 'noindex'] as $rule) {
            $this->assertContains($rule, $rules);
        }
        $this->assertNull(PageEvidence::url('javascript:alert(1)', 'https://example.com/'));
        $this->assertSame('https://example.com/a?x=1', PageEvidence::url('/a?x=1#anchor', 'https://example.com/'));
    }

    public function test_changes_compare_successful_same_version_and_are_idempotent(): void
    {
        $d = $this->domain();
        $old = $this->page($d, $this->data('<h1>Old</h1>'));
        app(AuditChanges::class)->record($old);
        $this->assertSame(0, $d->auditEvents()->count());
        $new = $this->page($d, $this->data());
        app(AuditChanges::class)->record($new);
        app(AuditChanges::class)->record($new);
        $this->assertSame(1, $d->auditEvents()->where('rule', 'title_missing')->where('direction', 'resolved')->count());
        $failed = $this->page($d, []);
        $failed->update(['error' => 'timeout']);
        app(AuditChanges::class)->record($failed);
        $count = $d->auditEvents()->count();
        app(AuditChanges::class)->record($this->page($d, $this->data('<h1>New version</h1>'), 2));
        $this->assertSame($count, $d->auditEvents()->count());
    }

    public function test_web_and_mobile_share_priorities_without_html_and_protect_access(): void
    {
        $d = $this->domain();
        $page = $this->page($d, $this->data('<img src="/x" onerror="alert(1)"><h1>Hi</h1>'));
        $this->actingAs($d->user)->get(route('domains.audit', $d))->assertOk()->assertSee('onerror', false)->assertDontSee('<img src="/x" onerror=', false);
        Passport::actingAs($d->user, ['read']);
        $response = $this->getJson(route('api.v1.domains.screen', ['domain' => $d, 'tab' => 'pages']))->assertOk();
        $this->assertSame(__('audit.rules.'.$page->data['findings'][0]['rule'].'.title'), $response->json('sections.1.data.items.0.title'));
        $this->assertStringNotContainsString('onerror', $response->getContent());
        $foreign = $this->domain();
        $this->actingAs($foreign->user)->get(route('domains.audit', $d))->assertForbidden();
        $this->actingAs($foreign->user)->get(route('domains.audit', ['domain' => $foreign, 'page' => $page->id]))->assertNotFound();
    }

    public function test_start_is_bounded_excludes_removed_and_duplicate_dispatches(): void
    {
        Queue::fake();
        $d = $this->domain();
        for ($i = 0; $i < 110; $i++) {
            $d->sitemapUrls()->create(['url' => 'https://example.com/page/'.$i, 'first_seen_at' => now(), 'last_seen_at' => now()]);
        }
        $d->sitemapUrls()->create(['url' => 'https://example.com/removed', 'first_seen_at' => now(), 'last_seen_at' => now(), 'removed_at' => now()]);
        $runner = app(AuditRunner::class);
        $run = $runner->start($d, true);
        $this->assertSame(101, $run->pages()->count());
        $this->assertSame(111, $run->total_urls);
        $this->assertSame($run->id, $runner->start($d, true)->id);
        Queue::assertPushed(RunPageAudit::class, 1);
    }

    public function test_queue_records_failures_without_false_success_and_finishes(): void
    {
        Queue::fake();
        $d = $this->domain();
        $run = app(AuditRunner::class)->start($d);
        $http = \Mockery::mock(AuditHttpClient::class);
        $http->shouldReceive('fetch')->once()->andReturn(['url' => $d->rootUrl(), 'chain' => [], 'response' => new Response(404, ['Content-Type' => 'text/html'], 'Not found')]);
        (new RunPageAudit($run->id))->handle($http, app(PageEvidence::class), app(AuditChanges::class));
        $this->assertSame('HTTP 404', $run->pages()->first()->error);
        (new CheckAuditLinks($run->id))->handle($http, app(AuditGroups::class));
        $this->assertSame('failed', $run->fresh()->status);
        $this->assertSame(0, $d->auditEvents()->count());
    }

    public function test_groups_only_include_active_pages_and_distinguish_unknown_links(): void
    {
        $d = $this->domain();
        $root = $this->page($d, $this->data());
        $run = $root->run;
        foreach (['active', 'removed'] as $name) {
            $url = 'https://example.com/'.$name;
            $d->sitemapUrls()->create(['url' => $url, 'first_seen_at' => now(), 'last_seen_at' => now(), 'removed_at' => $name === 'removed' ? now() : null]);
            $run->pages()->create(['url' => $url, 'url_hash' => hash('sha256', $url), 'in_sitemap' => true, 'data' => [...$this->data(), 'page_type' => 'general']]);
        }
        $run->update(['links' => ['https://example.com/nope' => ['status' => null, 'chain' => [], 'error' => 'Timeout']]]);
        $groups = app(AuditGroups::class)->build($run->fresh());
        $this->assertSame(2, count(collect($groups)->firstWhere('rule', 'duplicate_title')['urls']));
        $this->assertNotContains('broken_link', array_column($groups, 'rule'));
        $this->assertSame(['https://example.com/active'], collect($groups)->firstWhere('rule', 'unlinked')['urls']);
    }

    public function test_opportunity_thresholds_and_missing_rows_are_not_zero(): void
    {
        $gsc = app(GscOpportunities::class);
        $row = fn ($url, $clicks, $impressions, $position, $ctr) => ['keys' => [$url], 'clicks' => $clicks, 'impressions' => $impressions, 'position' => $position, 'ctr' => $ctr];
        $current = [$row('a', 10, 100, 4, .01), $row('b', 0, 99, 4, 0), $row('c', 0, 100, 16, 0)];
        $previous = [$row('a', 20, 100, 4, .2), $row('missing', 100, 100, 4, 1)];
        $items = $gsc->evaluate($current, $previous, [['keys' => ['query', 'a']], ['keys' => ['query', 'b']]]);
        $this->assertEqualsCanonicalizing(['growth', 'ctr', 'decline', 'overlap'], array_column($items, 'type'));
        $this->assertNotContains('missing', array_column($items, 'url'));
        $this->assertSame(50.0, collect($items)->firstWhere('type', 'decline')['loss_pct']);
    }

    public function test_gsc_periods_final_data_and_failure_states(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 8));
        $history = [];
        $stack = HandlerStack::create(new MockHandler([
            new Response(200, [], json_encode(['siteEntry' => [['siteUrl' => 'sc-domain:example.com', 'permissionLevel' => 'siteOwner']]])),
            new Response(200, [], '{"rows":[]}'), new Response(200, [], '{"rows":[]}'), new Response(200, [], '{"rows":[]}'),
        ]));
        $stack->push(Middleware::history($history));
        $result = (new GscOpportunities(new Client(['handler' => $stack])))->fetch('https://example.com/', 'token');
        $this->assertSame('insufficient', $result['status']);
        $body = json_decode((string) $history[1]['request']->getBody(), true);
        $this->assertSame('final', $body['dataState']);
        $this->assertSame(27.0, Carbon::parse($body['startDate'])->diffInDays(Carbon::parse($body['endDate'])));
        $this->assertSame('disconnected', app(GscOpportunities::class)->fetch('https://example.com/', null)['status']);
        $this->assertSame('error', (new GscOpportunities(new Client(['handler' => HandlerStack::create(new MockHandler([new Response(403)]))])))->fetch('https://example.com/', 'token')['status']);
    }

    public function test_read_only_members_cannot_start_or_refresh(): void
    {
        $d = $this->domain();
        $reader = User::factory()->create(['approved_at' => now()]);
        $d->members()->create(['user_id' => $reader->id, 'email' => $reader->email, 'permission' => 'read']);
        $this->actingAs($reader)->get(route('domains.audit', $d))->assertOk();
        $this->post(route('domains.audit.start', $d), ['scope' => 'home'])->assertForbidden();
        $this->post(route('domains.opportunities.refresh', $d))->assertForbidden();
    }

    public function test_retention_preserves_latest_success_for_each_url(): void
    {
        Queue::fake();
        $d = $this->domain();
        $this->travel(-100)->days();
        $old = $this->page($d, $this->data());
        $latestOld = $this->page($d, $this->data());
        $this->travelBack();
        $failed = $this->page($d, []);
        $failed->update(['error' => 'timeout', 'data' => null]);
        $this->artisan('insights:refresh')->assertSuccessful();
        $this->assertNull($old->fresh());
        $this->assertNotNull($latestOld->fresh());
        $this->assertNotNull($failed->fresh());
    }

    public function test_report_has_localized_metrics_and_history_and_paginates(): void
    {
        $d = $this->domain();
        $old = $this->page($d, $this->data('<h1>Before</h1>'));
        $page = $this->page($d, $this->data());
        app(AuditChanges::class)->record($page);
        $items = array_fill(0, 55, ['type' => 'growth', 'url' => 'https://example.com/', 'impressions' => 200, 'clicks' => 2, 'position' => 8, 'ctr' => 0.01]);
        $d->opportunitySnapshots()->create(['status' => 'ready', 'data' => [
            'start' => '2026-11-01', 'end' => '2026-11-28', 'previous_start' => '2026-10-04', 'previous_end' => '2026-10-31',
            'row_counts' => ['current' => 55, 'previous' => 55, 'queries' => 0], 'items' => $items,
        ]]);
        $response = $this->actingAs($d->user)->get(route('domains.audit', $d))->assertOk()->assertSee('Gösterim')->assertSee('opportunity_page=2', false);
        if ($path = getenv('AUDIT_PREVIEW_PATH')) {
            file_put_contents($path, $response->getContent());
        }
        $d->user->update(['locale' => 'en']);
        $this->get(route('domains.audit', $d))->assertOk()->assertSee('Page analysis')->assertSee('Impressions');
        $report = app(WeeklySeoReportBuilder::class)->build($d);
        $this->assertCount(3, $report['opportunities']);
        $this->assertNotEmpty($report['audit_events']);
        Passport::actingAs($d->user, ['read']);
        $response = $this->getJson(route('api.v1.changes'))->assertOk();
        $this->assertStringContainsString('/audit?page=', $response->json('items.0.web_url'));
    }

    public function test_http_client_rejects_non_public_and_external_redirect_targets(): void
    {
        $client = new AuditHttpClient(new Client);
        foreach (['http://127.0.0.1/', 'http://10.0.0.1/', 'http://192.168.0.1/', 'http://169.254.169.254/', 'http://127.0.0.1:8080/'] as $url) {
            try {
                $client->fetch($url, $url);
                $this->fail('Unsafe URL accepted');
            } catch (\RuntimeException $e) {
                $this->assertContains($e->getMessage(), ['Non-public address', 'Unsupported port']);
            }
        }
        $client = new class(new Client(['handler' => HandlerStack::create(new MockHandler([new Response(302, ['Location' => 'https://other.example/'])]))])) extends AuditHttpClient
        {
            protected function options(string $url): array
            {
                return ['allow_redirects' => false];
            }
        };
        $this->expectExceptionMessage('External redirect');
        $client->fetch('https://example.com/', 'https://example.com/');
    }

    public function test_gsc_parent_property_is_scoped_to_the_canonical_host(): void
    {
        $history = [];
        $stack = HandlerStack::create(new MockHandler([
            new Response(200, [], json_encode(['siteEntry' => [['siteUrl' => 'sc-domain:example.com', 'permissionLevel' => 'siteOwner']]])),
            new Response(200, [], '{}'), new Response(200, [], '{}'), new Response(200, [], '{}'),
        ]));
        $stack->push(Middleware::history($history));
        $result = (new GscOpportunities(new Client(['handler' => $stack])))->fetch('https://www.example.com/', 'token');
        $this->assertSame('sc-domain:example.com', $result['data']['property']);
        $body = json_decode((string) $history[1]['request']->getBody(), true);
        $this->assertSame('^https?://www\\.example\\.com/', $body['dimensionFilterGroups'][0]['filters'][0]['expression']);
    }

    public function test_successful_page_and_unknown_link_produce_partial_run(): void
    {
        Queue::fake();
        $d = $this->domain();
        $run = app(AuditRunner::class)->start($d);
        $http = \Mockery::mock(AuditHttpClient::class);
        $http->shouldReceive('fetch')->with('https://example.com/', 'https://example.com/')->once()->andReturn([
            'url' => 'https://example.com/', 'chain' => [],
            'response' => new Response(200, ['Content-Type' => 'text/html'], '<h1>Example</h1><a href="/private">Private</a>'),
        ]);
        $http->shouldReceive('fetch')->with('https://example.com/private', 'https://example.com/')->once()->andReturn([
            'url' => 'https://example.com/private', 'chain' => [], 'response' => new Response(403),
        ]);
        (new RunPageAudit($run->id))->handle($http, app(PageEvidence::class), app(AuditChanges::class));
        $this->assertNotNull($run->pages()->first()->data);
        (new RunPageAudit($run->id))->handle($http, app(PageEvidence::class), app(AuditChanges::class));
        Queue::assertPushed(CheckAuditLinks::class);
        (new CheckAuditLinks($run->id))->handle($http, app(AuditGroups::class));
        (new CheckAuditLinks($run->id))->handle($http, app(AuditGroups::class));
        $this->assertSame('partial', $run->fresh()->status);
        $this->assertSame('HTTP 403', $run->fresh()->links['https://example.com/private']['error']);
        $this->assertNotContains('broken_link', array_column($run->fresh()->groups, 'rule'));
        $this->assertTrue(method_exists(new RunPageAudit($run->id),'release'));
    }

    public function test_redirected_homepage_retains_context_and_fragment_links_are_excluded(): void
    {
        $data=app(PageEvidence::class)->analyze('https://example.com/tr', '<h1>Site</h1><a href="#content">Skip</a>', 'https://example.com/', '', true);
        $this->assertSame('homepage',$data['page_type']);
        $this->assertSame([],$data['links']);
        $this->assertNotContains('article_author',array_column($data['findings'],'rule'));
    }
}
