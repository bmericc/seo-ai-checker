# Page insights for web and mobile

Open **Domain → Pages → Page analysis**. The homepage does not require a
sitemap. Existing Lighthouse/on-page reports remain available.

The report includes page-context findings with escaped evidence, a heading
outline and JSON-LD diagnostics; Search Console opportunities; grouped site
issues; and new/resolved/changed findings. Suggestions are distinguished
from technical issues. Static HTML is analyzed, not JavaScript-rendered DOM.

## Limits and interpretation

- Site scans select the homepage plus up to 100 active sitemap URLs, ordered
  by path depth then URL. Up to 500 internal targets and five redirect hops
  are checked. Failed requests are not interpreted as healthy pages.
- Only 404/410 establish a broken link. Rate limiting, access restrictions
  and network failures remain unknown. Missing incoming links in a partial
  crawl do not prove an orphan page.
- GSC compares 28 finalized days ending three days ago against the preceding
  28 days, using Pacific dates. Each request retrieves up to 25,000 rows.
  Missing rows are not zero traffic. Thresholds are disclosed in the UI.
- Comparisons use successful same-version page results. The initial result
  is a baseline; failed checks never resolve findings. Reappearing findings
  are new again. Existing weekly email recipients/preferences are preserved.

## Deployment

Run `php artisan migrate`, then `php artisan queue:restart`. Production
requires an asynchronous queue such as database or Redis. Page/link jobs
process one target each and delay the next job using `REQUEST_DELAY_MS`.
Their timeout is 60 seconds; GSC jobs use 80 seconds. Queue `retry_after`
must exceed these values; the existing database default is 360 seconds.

The scheduler runs `insights:refresh` daily at 06:00 in application time.
It dispatches GSC work (successful refreshes are cached for 20 hours) and
prunes history after 90 days, preserving the latest successful result for
each URL, the latest attempt and latest GSC snapshot. Scans are manually
started; this command does not automatically crawl sites. OAuth credentials
belong to the domain owner; existing domain access controls apply.

Run status and coverage appear in reports. Worker failures use Laravel's
`failed_jobs`; a new start marks an unfinished run older than 12 hours failed.
The crawler requires cURL and public IPv4 DNS resolution. It pins DNS per
hop, rejects private IPs, external redirects and nonstandard ports, and
limits responses to 2 MB.

## Mobile

The existing Expo app lives at `/Users/bmericc/AndroidProjects/seo-checker`.
`/api/v1/domains/{id}/screen?tab=pages` uses existing section types for
priorities/groups, including when there is no sitemap. `tab=opportunities`
returns five candidates. No HTML evidence is sent in native API responses.
`/api/v1/changes` adds optional `web_url` for authenticated WebView details;
older apps retain domain navigation. Deploy the compatible server first.

No native module or push permission is added. Run mobile lint/typecheck and
iOS/Android Expo export before release. Store submission and real-device
session/back-navigation testing are separate release verification steps.
