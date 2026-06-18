=== GetSEOAgent — AI Bulk SEO Chat ===
Contributors: kirilludrugov
Tags: seo, bulk, ai, chat, content
Requires at least: 6.4
Tested up to: 7.0
Requires PHP: 8.1
Stable tag: 1.4.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Bulk SEO rewrites through chat. Sample-and-extrapolate UX, sits on top of RankMath, Yoast, AIOSEO, or SEOPress.

== Description ==

GetSEOAgent rewrites SEO titles, meta descriptions, focus keywords, and OG titles for many posts at once, through a chat dialog inside your WordPress admin. The wedge: instead of a per-post AI button, you describe the style on a sample of 5 posts, approve the diff, and the agent applies the same pattern to the remaining N posts in a single bulk operation.

The plugin does not replace your existing SEO plugin — it augments whichever one you have installed. SEO fields are written through that plugin's storage (RankMath, Yoast SEO, All in One SEO, SEOPress), so your existing analysis, sitemaps, and rich snippets keep working.

Beyond bulk rewrites, the agent also audits and repairs the structural SEO of your site — broken internal links, 301 redirect chains, navigation-menu links, hreflang annotations, Core Web Vitals config, image alt text, and existing Schema.org markup — and generates Article, FAQPage, and HowTo schema (JSON-LD) through your active SEO plugin. It can also ingest a Screaming Frog crawl export and work through the findings, and a site-level Brief keeps every rewrite on your niche and voice. Every audit is free; the apply / repair actions and schema generation are Pro / Agency service tiers, and every change is recorded with one-click rollback.

= How it works =

1. Open the SEO Agent panel in your WordPress admin.
2. Type what you want — for example: "rewrite the meta descriptions on my last 50 product pages to feel more conversational".
3. The agent fetches a sample, proposes diffs, you approve.
4. Approve the bulk run; the agent applies the same style to all matched posts, with full audit history and one-click rollback.

= Key features =

* Bulk title / description / focus keyword / OG title rewrites — chat-driven.
* Sample-and-extrapolate workflow: review 5 diffs, then apply to N.
* Audit log for every change with before/after values and per-job rollback.
* Adapter layer auto-detects RankMath, Yoast SEO, AIOSEO, or SEOPress.
* Site plumbing audits — broken internal links, redirect chains, navigation menus, hreflang, and URL status; repairs apply with full audit history and rollback.
* Schema.org generation — Article, FAQPage, and HowTo JSON-LD, written through Rank Math / Yoast natively or the plugin's own renderer for AIOSEO / SEOPress — plus defect audit and additive repair of existing markup.
* Speed audit and apply — PageSpeed Insights diagnosis with applyable, rollback-able config-plane fixes.
* Image alt-text — vision-generated alt text for Media Library images, with per-job rollback.
* Crawl CSV ingestion — upload a Screaming Frog export; the agent fixes what it can and says honestly what it can't.
* Site Brief — your niche, audience, and voice injected into every chat and rewrite.
* Cancel a bulk job mid-flight — partial work is preserved and rollback-able.
* Connects to the GetSEOAgent service for AI processing — free tier available, Pro / Agency plans offer higher monthly quotas. See https://getseoagent.app/pricing.

= Bring your own Anthropic API key =

You provide your own Anthropic API key in plugin settings. It is stored encrypted in `wp_options` using your site's `AUTH_KEY`. Each chat request sends the key once to our backend over HTTPS; we forward the key to Anthropic's API for that request and do not persist it.

= Source code =

Built from public sources at https://github.com/getseoagent/wp-ai-seo-agent — the bundled JavaScript in `assets/dist/` is generated from React/TypeScript in `plugin-app/src/` using Vite + Bun (or npm). Full build instructions are in the "Source Code & Build Instructions" section below.

== Compatibility ==

GetSEOAgent works with all four major WordPress SEO plugins. It reads and writes to whichever one is active, without replacing or duplicating their behavior:

* **Rank Math** — full read+write parity (titles, descriptions, focus keywords, OG titles).
* **Yoast SEO** — full read+write parity.
* **All in One SEO (AIOSEO 4.x+)** — full read+write parity. Requires AIOSEO's data table (`{prefix}aioseo_posts`) to be present.
* **SEOPress** — full read+write parity for titles, descriptions, focus keywords. OG title editing requires SEOPress's Social Networks module to be active.

If two or more SEO plugins are simultaneously active, GetSEOAgent writes through the first detected (priority order: Rank Math > Yoast > AIOSEO > SEOPress) and shows an admin notice naming the secondaries. To avoid metadata drift, disable the unused plugin.

If no SEO plugin is active, GetSEOAgent can still read and write WordPress post titles — install Rank Math, Yoast, AIOSEO, or SEOPress to manage full SEO metadata (meta descriptions, focus keywords, OG titles).

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/getseoagent/`, or install through the WordPress plugin directory.
2. Activate the plugin through the **Plugins** screen.
3. Go to **SEO Agent → Settings**, paste your Anthropic API key.
4. Go to **SEO Agent → Subscription**, paste a GetSEOAgent license key (the free tier at https://getseoagent.app/pricing requires no card).
5. Go to **SEO Agent** to start a chat.

== Source Code & Build Instructions ==

The minified JavaScript and CSS bundled in `assets/dist/` are built from React/TypeScript sources hosted publicly at:

https://github.com/getseoagent/wp-ai-seo-agent

* Source location in the repo: `plugin-app/src/`
* Build tool: Vite + Bun (or npm)
* Build command: `cd plugin-app && bun install && bun run build` (or `npm install && npm run build`)
* Output: Vite writes the bundle directly into `plugin/assets/dist/` (configured output directory in `plugin-app/vite.config.ts`)

A standalone build of the production bundle reproduces the exact files shipped in `assets/dist/`. Each emitted JavaScript chunk also begins with a `/*! Source: https://github.com/getseoagent/wp-ai-seo-agent — see plugin-app/src/ */` banner, so the minified bundle is never opaque.

== Frequently Asked Questions ==

= Do I need an Anthropic account? =

Yes. The plugin is bring-your-own-key — you create an Anthropic account, generate an API key, and paste it into plugin settings. The plugin never persists the key beyond the in-memory forwarding for each chat request.

= Does it replace my existing SEO plugin (Yoast, RankMath, etc.)? =

No. It writes through your existing plugin's storage, so all your analysis, sitemaps, and schema markup keep working unchanged.

= Can I undo a bulk run? =

Yes. Every change is recorded in an audit log keyed by job ID. Click **Rollback all** on any completed bulk job and the original values are restored.

= Does the plugin work without a paid plan? =

The plugin code is fully functional GPL — nothing inside it is locked. AI processing runs on the GetSEOAgent service, which has a free tier (limited monthly quota) and Pro / Agency plans with larger quotas. See https://getseoagent.app/pricing for the current limits.

= Does the plugin work on shared hosting? =

Yes. AI processing and bulk job orchestration run on the GetSEOAgent backend (Node.js service hosted on Hetzner Cloud); your WordPress server only makes HTTPS requests to that backend. The backend is also open-source and self-hostable if you'd rather keep all traffic on your own infrastructure — see https://github.com/getseoagent/wp-ai-seo-agent/blob/main/docs/self-hosting.md.

= Is my post content sent to a third party? =

Yes. To rewrite your SEO fields, the relevant post title, content, and existing SEO fields are sent to Anthropic's API via our backend, using your API key. See the **Third Party Services** section below.

== Screenshots ==

1. Chat panel with a bulk-rewrite proposal — five sample diffs the user can approve before running on the rest.
2. Bulk progress bar showing live per-post status; cancel button stays available throughout.
3. Bulk summary card with rollback affordance — every job is reversible.
4. Subscription tab — license status, next renewal, masked card, cancel button.

== Changelog ==

= 1.4.1 =
* Fix: rolling back a change, and applying content image speed fixes, returned a server error in 1.4.0 — two helper classes were loaded only in the test environment, not at runtime. They now load correctly, restoring rollback and content image fixes.
* Fix: rolling back by a job reference that matched no changes reported success instead of reporting that nothing was rolled back.

= 1.4.0 =
* New: **Style presets** — save a set of style hints under a name in chat ("blog tone", "no emojis, brand-first") and reuse them in later rewrites instead of re-typing them (free).
* New: **Per-post brief** — give the agent page-specific guidance for a single post ("emphasize lab-testing, don't change the title"); it's remembered and applied whenever that post is rewritten, layered on top of your Site Brief (free).
* New: **Prompt library** — save reusable task prompts ("E-E-A-T pass", "local-business angle") and apply them to posts later from chat (free).
* New: **Content image speed fixes** — the image fixes deferred in 1.3.0 now apply: add missing width/height, lazy-load below-the-fold images, and serve WebP via `<picture>` where a WebP file already exists — per post or site-wide, recorded in history and reversible (Pro / Agency). The first image is left eager to protect Largest Contentful Paint.
* New: **Getting-started checklist** — a first-run checklist under **SEO Agent** that walks you through connecting your API key, your detected SEO plugin, your Site Brief, and your first change.
* Fix: on installs without a Composer autoloader the Site Brief settings section and chat could fail to load — the plugin now explicitly loads those classes.
* Compat: tested up to WordPress 7.0.

= 1.3.0 =
* New: **Speed-fix apply** — the config-plane fixes proposed by Speed Audit can now be applied and rolled back: head `preload` / `preconnect` / `dns-prefetch` hints, deferring or dequeuing scripts, and disabling emoji / dashicons / jquery-migrate — site-wide or per-template with one-click rollback (Pro / Agency). Image and content fixes (img dimensions, lazy-load, WebP) remain on the roadmap.
* New: **Hreflang repair** — the two additive hreflang defects, missing return tags and a missing `x-default`, can now be repaired via the site's own `<head>` and rolled back (Pro / Agency); defects in another plugin's hreflang output are flagged for fixing at the source.
* New: **Schema defect audit & repair** — the agent audits existing Schema.org markup for defects (free) and repairs missing required Article fields — headline, image, dates, author, and publisher/logo — backfilled from your site's own data and rolled back with one click (Pro / Agency). Content-level FAQPage and HowTo issues are flagged for fixing at the source.
* New: **Image alt-text generation** — audit Media Library images for missing alt text (free) and generate descriptive alt text from the images themselves using Claude vision, applied with per-job rollback (Pro / Agency).
* New: **Crawl CSV ingestion** — upload a Screaming Frog crawl export in chat; the agent reads the findings, says honestly which it can fix and which it can't, and applies fixes through its existing tools. Up to 10 MB / 20,000 rows per upload; querying the upload is free.
* New: **Site Brief** — describe your site once (niche, audience, voice, banned phrases) under **SEO Agent → Settings**; the brief is injected into every chat and rewrite so the agent stays on-voice.
* Groundwork: **Search Console outcome tracking** (optional, Pro) — connect UI in the Subscription tab plus attribution tooling that ties position / CTR / click changes to the agent's rewrites. Rolling out gradually while Google's OAuth app verification completes; the Third Party Services section describes exactly what is shared if you connect.
* Compat: tested up to WordPress 7.0.

= 1.2.0 =
* New: **Site Plumbing audits** — audit and repair structural SEO issues through chat:
    * **Broken internal links** — finds post-content links to dead or redirected URLs and repoints them to the live target.
    * **Redirect chains** — maps the redirect graph, flags multi-hop chains and loops, and collapses a chain to a single 301.
    * **Navigation menus** — finds menu items pointing at trashed, redirected, or broken URLs and repairs or bulk-removes them.
    * **Hreflang** — audits `<head>` hreflang annotations for missing return tags, invalid locales, and broken cluster reciprocity (read-only diagnosis).
    * **URL status** — on-demand, cached HTTP status checks for a set of URLs.
* New: **Schema.org generation** — generate Article, FAQPage, and HowTo JSON-LD for a post. Generation writes through your active SEO plugin where supported (Rank Math natively, Yoast via the `wpseo_schema_graph` filter) or via the plugin's own Fallback renderer (AIOSEO, SEOPress free).
* New: every audit is free; every apply/repair action (link repoint, redirect-chain collapse, menu repair, schema generation) is a Pro / Agency service tier, recorded in history and reversible via per-job rollback.
* Internal: Site Plumbing shares one URL-canonicalization and History/rollback layer across links, menus, redirects, and schema.
* Compat: tested up to WordPress 7.0.

= 1.1.0 =
* New: **Speed Audit** — agent runs Google PageSpeed Insights for any URL on mobile/desktop, diagnoses Core Web Vitals issues, and proposes fixes. Read-only diagnosis in this release; the apply path follows in a later version.
* New: `detect_template_type` and `detect_speed_optimizers` tools, plus `/template-info` and `/speed-optimizers` REST endpoints to ground the audit in your site's structure.
* New: PageSpeed Insights API key field under **SEO Agent → Settings** (BYO; Google Cloud free tier sufficient — encrypted at rest using your site's `AUTH_KEY`).
* New: **Yoast SEO**, **AIOSEO 4.x+**, and **SEOPress** adapters with full read+write parity (titles, descriptions, focus keywords, OG titles). Joins the existing Rank Math adapter.
* New: Multi-active SEO plugin detection — admin notice + in-chat banner when two or more SEO plugins are simultaneously active, naming the active secondaries.
* Internal: `Adapter_Factory::detect()` returns the prioritized list of all detected SEO plugins; `make_primary()` selects the write target.
* Internal: SpeedAuditCard component (Core Web Vitals badges, reachable/unreachable lists, free-tier upgrade prompt).
* Pricing: per-license daily PSI cap on Pro (500/day); Agency unlimited.

= 1.0.2 =
* Compliance (wp.org review): source-code visibility — added a "Source code" subsection to the Description and moved the full "Source Code & Build Instructions" section to immediately after Installation (was previously between Screenshots and Changelog) so the public GitHub link and Vite/Bun build steps appear higher on the rendered plugin page.
* Compliance (wp.org review): added a `/*! Source: https://github.com/getseoagent/wp-ai-seo-agent — see plugin-app/src/ */` banner to every JavaScript chunk emitted by Vite via `rollupOptions.output.banner`, so even the raw minified bundle points reviewers and developers to the public source.

= 1.0.1 =
* Compliance: rewrote the SSE chat-stream proxy to use `wp_remote_post()` together with the `http_api_curl` filter (per the WordPress HTTP API guideline). All `curl_*` calls have been removed from the plugin's own code; chunk-by-chunk SSE streaming is preserved by attaching `CURLOPT_WRITEFUNCTION` to the WP-managed cURL handle inside the filter.
* Compliance: rewrote tier-related copy in `readme.txt` and the Subscription page so that Pro / Agency are described as **service tiers** of the external GetSEOAgent API (Akismet / Jetpack model), not as plugin-locked features. No PHP feature gates exist or are introduced; the plugin code is fully functional GPL.
* Compliance: extracted the diagnose-button and subscription-cancel inline `<script>` blocks into enqueued JS files (`assets/admin/diagnose.js`, `assets/admin/subscription.js`), wired via `wp_enqueue_script` + `wp_localize_script`.
* Docs: added a "Source Code" section in `readme.txt` pointing to the public GitHub repository and the Vite/Bun build steps that reproduce the shipped bundle.

= 1.0.0 =
* Initial wp.org release.
* Bulk title / description / focus keyword / OG title rewrites via chat.
* Sample-and-extrapolate UX with 5 sample diffs and one-click apply-to-remaining.
* Audit log + per-job rollback.
* Adapter layer for RankMath, Yoast SEO, AIOSEO, SEOPress (read + write).
* Subscription admin tab with cancel-anytime.
* Subscription support for the GetSEOAgent service plans (free / Pro / Agency).

== Upgrade Notice ==

= 1.3.0 =
Adds apply paths for Speed Audit (config-plane), hreflang repair, schema defect repair, image alt-text generation, Screaming Frog CSV ingestion, and a site-wide Brief. Audits stay free; apply / repair actions are Pro / Agency service tiers. Tested up to WordPress 7.0.

= 1.2.0 =
Adds Site Plumbing audits (broken links, redirect chains, menu repair, hreflang, URL status) and Schema.org generation (Article / FAQPage / HowTo), all driven through chat. Audits are free; apply / repair actions and schema generation are Pro / Agency service tiers. Tested up to WordPress 7.0.

= 1.1.0 =
Adds Speed Audit (Google PageSpeed Insights diagnosis with proposed fixes) and full read+write adapters for Yoast SEO, AIOSEO, and SEOPress alongside the existing Rank Math support. Optional BYO PageSpeed Insights API key in Settings unlocks Speed Audit; the rest is free.

= 1.0.2 =
Documentation-only — re-locates the source-code link and Vite/Bun build instructions to a more prominent position in `readme.txt` and adds a source-link banner to bundled JS. No functional changes.

= 1.0.1 =
Compliance fixes for the wp.org Plugin Directory review (HTTP API, source-code link, service-tier copy, enqueued admin scripts). No functional changes.

= 1.0.0 =
First public release.

== Third Party Services ==

This plugin connects to the following third-party services. By using GetSEOAgent you agree to the terms and privacy policies of each.

**1. Anthropic API (anthropic.com)**

What is sent: post title, post content excerpts, existing SEO field values for the posts you ask the agent to operate on, plus your Anthropic API key. When generating image alt text, downscaled copies of the selected Media Library images are also sent through our backend to Anthropic's Claude API for vision analysis.
When: each chat turn that proposes or applies a rewrite, including alt-text generation.
Why: to generate the SEO rewrite text, and to describe images for alt text.
Terms: https://www.anthropic.com/legal/commercial-terms
Privacy: https://www.anthropic.com/legal/privacy

**2. GetSEOAgent backend (managed by SEO-FRIENDLY, hosted on Hetzner Cloud)**

What is sent: chat session messages, post IDs, the SEO operations you ask for, your license key (if set), and the site URL of your WordPress install. Your Anthropic API key is forwarded once per request and not persisted on the backend.
When: each chat turn.
Why: the agent loop, bulk job orchestration, and license verification run server-side; the WordPress plugin is a thin client.
Privacy: https://www.seo-friendly.org/privacy
Terms: https://www.seo-friendly.org/terms

**3. Google Search Console (optional; Pro service tier, v1.3+)**

What is sent: when you choose to connect Search Console from the Subscription tab, you authorize access through Google's OAuth consent screen. The GetSEOAgent backend then reads search-performance metrics (impressions, clicks, CTR, average position) for the property matching your site, on demand, to attribute changes to the rewrites the agent made. The plugin itself never receives Google's OAuth client secret, and no Search Console data is sent to Anthropic.
When: only after you connect, and only when you ask the agent about search-performance outcomes (read-only).
Why: to attribute position/CTR/click changes to specific SEO rewrites (the outcome loop). This is entirely optional — the plugin is fully functional without it.
Scope requested: https://www.googleapis.com/auth/webmasters.readonly (read-only).
Terms: https://policies.google.com/terms
Privacy: https://policies.google.com/privacy

A self-hosted backend is available if you prefer to keep all traffic on your own infrastructure — see https://github.com/getseoagent/wp-ai-seo-agent/blob/main/docs/self-hosting.md for setup notes.
