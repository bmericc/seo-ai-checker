🇬🇧 English | [🇹🇷 Türkçe](README.tr.md)

# SEO / AI Overview Checker

<p align="center">
  <a href="https://github.com/bmericc/seo-ai-checker/actions/workflows/tests.yml"><img src="https://github.com/bmericc/seo-ai-checker/actions/workflows/tests.yml/badge.svg" alt="tests"></a>
  <a href="https://scorecard.dev/viewer/?uri=github.com/bmericc/seo-ai-checker"><img src="https://api.scorecard.dev/projects/github.com/bmericc/seo-ai-checker/badge" alt="OpenSSF Scorecard"></a>
  <a href="https://github.com/bmericc/seo-ai-checker/actions/workflows/docker.yml"><img src="https://img.shields.io/github/actions/workflow/status/bmericc/seo-ai-checker/docker.yml?label=docker&logo=docker&logoColor=white" alt="Docker image"></a>
  <a href="https://github.com/bmericc/seo-ai-checker/releases/latest"><img src="https://img.shields.io/github/v/release/bmericc/seo-ai-checker" alt="Latest release"></a>
  <a href="https://github.com/bmericc/seo-ai-checker/actions/workflows/tests.yml"><img src="https://img.shields.io/badge/PHP-8.4%20%7C%208.5%20%7C%208.6%20tested-777BB4?logo=php&logoColor=white" alt="PHP 8.4, 8.5 and 8.6 tested in CI"></a>
  <a href="https://laravel.com"><img src="https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white" alt="Laravel 13"></a>
  <a href="https://modelcontextprotocol.io"><img src="https://img.shields.io/badge/MCP-server-6E56CF" alt="Model Context Protocol server"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-GPL--3.0-blue" alt="GPL-3.0"></a>
  <a href="https://github.com/sponsors/bmericc"><img src="https://img.shields.io/badge/sponsor-%E2%9D%A4-ea4aaa?logo=githubsponsors" alt="Sponsor"></a>
</p>

A **Laravel** dashboard that shows where a site stands in **classic Google
search** and in **AI answers**: Google rankings, Google **AI Overview**
citations, and whether **ChatGPT, Claude, Gemini and Perplexity** mention
or cite the site. It finds technical problems, ranks them by impact and
says how to fix each one. It runs on your own server (or locally with
Docker), keeps the history in a database and is protected by Google sign-in.

The interface is available in **English and Turkish**. It follows the
browser language (Turkish browsers get Turkish, all others English), and
each user can change it later under **Settings**.

![Domain overview](docs/images/screenshots/en-domain-overview.png)

More screenshots: [Feature guide](docs/features.md).

## Features

- **Google rankings** — fetches the top ~20 organic results for each
  tracked keyword (direct scraping or the DataForSEO API) and records your
  position on every check.
- **Google AI Overview** — detects the AI Overview box, lists the cited
  domains and tells you whether your site is one of them. A stability view
  shows, over the last 10 checks, how often an AI Overview appears, how
  persistently your site stays cited and how volatile the result is.
- **AI assistant visibility** — asks ChatGPT, Claude, Gemini and
  Perplexity a real customer question and records who is mentioned, who is
  cited and which competitors are recommended. **Prompt Explorer** lets
  admins ask any question across all four at once, with a wizard that
  suggests brand-free question variations from your keywords. A **Share of Model**
  matrix shows how often each assistant mentions your site versus your SERP
  competitors.
- **Site health** — AI bots in `robots.txt`, sitemap, `llms.txt`, HTTPS
  redirect, security headers, canonical host and WHOIS/domain age, with a
  health score and a prioritized issue list. Changes between two checks are
  highlighted. An **llms.txt generator** builds a draft from your sitemap
  pages, ready to review and upload, and an existing `llms.txt` is checked
  for format problems (HTML instead of text, missing title/summary/links);
  when it is missing, the issue card links straight to the generator.
- **Speed and page quality** — Lighthouse scores via the PageSpeed Insights
  API (no Chrome needed on the server), real-user CrUX data, and on-page SEO
  per page: title/meta, headings, images, structured data, hreflang.
- **Competitors** — mark the domains found in the SERP as tracked or
  ignored, or add one by hand. Tracked competitors drive the Share of Model
  rows, and a **keyword gap** lists the keywords they rank for that you do
  not track yet (DataForSEO Labs `ranked_keywords`, with a free homepage +
  sitemap crawl fallback), ready to add in one click. Admins keep a global
  **competitor blacklist** (e.g. `google.com`, `facebook.com`) that is never
  offered as a competitor.
- **Backlinks** — a Backlink tab on each domain with the referring domain
  summary, a trend chart, anchor texts and new/lost referring domains.
  Three sources are merged into one list without duplicates, each row
  labelled with where it came from:
  - **DataForSEO Backlinks API** (paid, about $0.13 per fetch): summary,
    top 100 referring domains, anchors, new and lost domains. Fetched
    monthly and on demand with "Refresh now".
  - **CrawlGraph / Common Crawl** (free tier, 15 lookups a month): linking
    domains from the open Common Crawl web graph, refreshed quarterly and
    queried only when a new archive is released.
  - **Bing Webmaster Tools** (free, your own verified sites): the sites
    linking to your most-linked pages (`GetUrlLinks`), collected with each
    site check.
- **Your own data** — connect Google Search Console, GA4 and Bing Webmaster
  Tools per user (OAuth) to see clicks, visitors and backlinks next to the
  checks.
- **IndexNow** — generates and verifies the key file and submits new or
  changed URLs (or the whole sitemap) to IndexNow search engines.
- **Sharing and reports** — read-only report links that need no login, and
  a weekly SEO summary email.
- **MCP server** — connect Claude, ChatGPT, Cursor or Claude Code with
  OAuth and your Google account; the assistant sees only your domains and
  cannot delete anything. See [MCP server](docs/MCP.md).
- **Access control** — invite-only Google sign-in, admin approval of new
  users, members see only their own domains. Login returns to the address
  it started on, so one install can be served from several domains (add
  each one's `/auth/google/callback` in Google Console).

## Important limitations and legal notice

- By default rankings use **direct HTTP scraping**; set
  `DATAFORSEO_LOGIN`/`DATAFORSEO_PASSWORD` to use the DataForSEO API
  instead for more reliable results. With `SERP_PROVIDER=fallback` the app
  scrapes first and only sends a query to DataForSEO when Google blocks it,
  so you pay only for blocked queries (mobile SERP is skipped in this mode). With scraping, Google frequently blocks automated requests with a
  CAPTCHA/"unusual traffic" page or a redirect requiring JavaScript
  verification (`/httpservice/retry/enablejs`). The app detects these
  cases and reports them as "blocked" — check this first if you're not
  getting results.
- **AI Overview is usually rendered client-side (via JavaScript)** and can
  vary by account/location/device. This tool only inspects the static
  HTML response, so detection is **best-effort**; an AI Overview that's
  actually visible to a real user may not be captured here.
- Google's SERP HTML structure changes frequently; the parsing logic
  relies on general heuristic rules and may need updating over time (see
  `ai_overview_markers` and `ai_overview_selectors` in `config/seo.php`).
- Only use this tool to audit **your own sites, or sites you have explicit
  permission for**, at a reasonable request rate (`REQUEST_DELAY_MS`).
  Respect Google's terms of service and robots.txt rules; do not configure
  it for heavy or mass scraping.
- The PageSpeed Insights API has a very low quota when used **without an
  API key** and you can quickly hit "Quota exceeded"; getting a
  `PSI_API_KEY` is recommended for real usage (see below).

## Quick start (Docker)

```bash
docker network create npm_proxy   # one-time, see docs/docker.md
cp .env.docker.example .env

docker compose build
docker compose up -d

docker compose exec app php artisan migrate
```

The dashboard runs at `http://localhost:8080` by default.

Prefer not to build? A prebuilt **amd64/arm64** image (nginx + php-fpm) is published for
every release on GHCR (`ghcr.io/bmericc/seo-ai-checker`) and Docker Hub
(`bmericc/seo-ai-checker`); run them with `docker-compose.release.yml`, see
[Prebuilt images](docs/docker.md#prebuilt-images-no-build).

Continue with [Web dashboard](docs/web-dashboard.md) to set up Google login.

## Documentation

- [Page insights and mobile reports](docs/page-insights.md) — deployment, coverage and API compatibility.

- [Feature guide](docs/features.md) — a screen-by-screen tour with
  screenshots: what each part shows and which API it needs.
- [Docker installation steps](docs/docker-install.md) — step-by-step
  install from the prebuilt image or from source, all API keys, upgrades
  and backups.
- [Running with Docker](docs/docker.md) — dev, production, prebuilt images,
  behind nginx-proxy-manager, and manual (no Docker) setup.
- [Scheduled tasks](docs/scheduled-tasks.md) — what runs automatically,
  when, and what it costs.
- [Web dashboard](docs/web-dashboard.md) — Google OAuth setup, `.env`
  reference, deploying without Docker, and day-to-day usage.
- [User management and admin panel](docs/admin.md) — approving users,
  admin roles.
- [MCP server](docs/MCP.md) — connecting AI assistants, scopes and tools.
- [Architecture](docs/architecture.md) — project structure, how AI
  Overview detection and the Lighthouse integration work, database
  schema, and key services.
- [Development](docs/development.md) — local setup and running tests.
- [Changelog](CHANGELOG.md) — what changed in each release.
- [Contributing](CONTRIBUTING.md) — reporting bugs and sending changes.
- [Security policy](SECURITY.md) — reporting vulnerabilities privately.

Every document is also available in Turkish.

## License

Licensed under the [GNU General Public License v3.0 or later](LICENSE) (GPL-3.0-or-later).
