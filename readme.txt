=== WD SEO ===
Contributors: wilderness.dev
Tags: seo, llms.txt, markdown, schema, sitemap
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.8.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lean WordPress SEO with clean titles, meta tags, JSON-LD schema, core sitemaps, /llms.txt, Markdown copies, WP-CLI, and Abilities API.

== Description ==

WD SEO is a lean, standard WordPress SEO plugin built by wilderness.dev. It focuses on what search engines and AI agents actually use, without upsells, dashboard widgets, admin notices, or bloat.

= Included features =
* **Titles & Meta Descriptions**: Per-site, per-post-type, per-taxonomy, and per-item overrides with token chips and clean fallbacks.
* **Canonicals & Robots**: Clean canonical URLs and robots directives (noindex/nofollow, max-snippet, max-image-preview, max-video-preview).
* **Open Graph & X/Twitter Cards**: Clean social metadata with featured image and site icon fallbacks.
* **Lean JSON-LD Schema Graph**: WebSite, Organization/Person, WebPage, BreadcrumbList, and Article (including text/markdown MediaObject encoding).
* **XML Sitemap Controls**: Built on WordPress core `wp-sitemap.xml` with per-post-type, per-taxonomy, per-post, and per-term exclusions, automatic noindex exclusion, and optional `/sitemap_index.xml` redirect.
* **AI-Agent Layer**: Generates `/llms.txt` and `/llms-full.txt`, serves Markdown copies (`.md` URLs, `?format=markdown`, `Accept: text/markdown`), and advertises them via HTML `<link>` and HTTP `Link` headers.
* **SEO Audit Index**: Custom database table (`{prefix}wd_seo_index`) with batched rebuilds and incremental updates for fast missing/duplicate title and description checks even on 20,000+ post sites.
* **Optional PageSpeed Insights**: Off by default. When explicitly enabled, checks homepage performance, accessibility, best practices, and SEO scores on mobile and desktop.
* **Agent & Developer Controls**: Full WP-CLI (`wp wd-seo`), REST `register_meta` (`show_in_rest`), and WordPress Abilities API registrations for MCP Adapter.

== Installation ==

1. Upload the `wd-seo` folder to `/wp-content/plugins/`, or install the release zip from **Plugins > Add New > Upload Plugin**.
2. Activate **WD SEO** through the **Plugins** screen in WordPress.
3. Configure site-wide defaults under **Settings > SEO**.
4. Edit per-post or per-term overrides in the **SEO** meta box or taxonomy edit screen.


== Our promise ==

WD SEO has no setup wizard, no upsells, no accounts, and no telemetry. Nothing leaves your site except the optional PageSpeed Insights request to Google, and only when you enable it. The health check makes loopback requests to your own site only.

== External services ==

This plugin makes **no external API calls by default**.

= Google PageSpeed Insights API (optional, opt-in) =

If you explicitly enable **Enable PageSpeed Insights scores** under **Settings > SEO > Audit**, the plugin sends your site's public homepage URL (and your optional Google API key, if configured) to Google's PageSpeed Insights API (`https://www.googleapis.com/pagespeedonline/v5/runPagespeed`) when you click **Run again** or on the schedule you choose (weekly or monthly). No user personal data is sent.

* Google Terms of Service: https://policies.google.com/terms
* Google Privacy Policy: https://policies.google.com/privacy
* PageSpeed Insights API Documentation: https://developers.google.com/speed/docs/insights/v5/about

== Filters ==

* `wd_seo_llms_links` — Append structured links (`title`, `url`, `description`, optional `section`) to `/llms.txt`.
* `wd_seo_llms_intro_links` — Append bullet lines under "How to read this site as an agent" in `/llms.txt`.
* `wd_seo_llms_sections` — Append custom sections (`heading`, `lines`) before `## Optional`.
* `wd_seo_llms_full_intro` — Prepend extra intro lines in `/llms-full.txt`.
* `wd_seo_llms_post_types` — Filter public post types included in `/llms.txt` and `/llms-full.txt`.
* `wd_seo_llms_max_items` / `wd_seo_llms_full_max_items` — Filter item caps.
* `wd_seo_llms_txt` / `wd_seo_llms_full_txt` — Filter final generated text.
* `wd_seo_schema_graph` — Filter the JSON-LD `@graph` array.
* `wd_seo_title` — Filter the resolved document title; also used for og:title and twitter:title unless a social title is set.
* `wd_seo_description` — Filter the resolved meta description; also used for og:description and twitter:description unless set.
* `wd_seo_canonical` — Filter the canonical URL (also og:url).
* `wd_seo_og_title` / `wd_seo_og_description` — Filter the Open Graph title and description when no social override is set.
* `wd_seo_robots` — Filter the wp_robots directives after WD SEO sets them.
* `wd_seo_markdown_post_types` — Filter post types exposing Markdown endpoints.
* `wd_seo_markdown_posts_limit` — Filter posts-page Markdown archive limit.
* `wd_seo_admin_bar_enabled` — Filter front-end admin bar SEO menu visibility.

== Changelog ==

= 0.8.0 =
* Added front-end filters so themes can adjust WD SEO output: wd_seo_title, wd_seo_description, wd_seo_canonical, wd_seo_og_title, wd_seo_og_description and wd_seo_robots.
* Added the %%term_hierarchy%% title token (term ancestors and the term, joined with the title separator, as in Yoast SEO). The Yoast importer now converts Yoast's %%term_hierarchy%% instead of skipping those term titles.

= 0.7.0 =
* Added wp wd-seo info [--format=json|table] and GET /wp-json/wd-seo/v1/info listing commands, settings, and template variables.
* Added wp wd-seo settings export [--file=<path>] and wp wd-seo settings import <file> [--dry-run]. Import validates the schema version, types, and allowed values, reports unknown or invalid keys, shows the changes, and never imports secrets.
* Added wp wd-seo check [--format=json|table] and GET /wp-json/wd-seo/v1/check. Public callers receive only id and status, cached for five minutes. Administrators receive full details.
* Added wp wd-seo cleanup yoast [--dry-run] [--yes] [--restore=<backup>]. Dry-run is the default. Deletion writes and verifies a backup first. Yoast tables are listed and not dropped.
* Documented that WD SEO has no setup wizard, upsells, accounts, or telemetry.
* Fixed a false title tag warning on block themes, and listed separate arguments for settings export and settings import in wp wd-seo info.

= 0.6.0 =
* Added a Yoast SEO importer: an Import from Yoast SEO section on Settings → SEO → Audit (shown when Yoast data exists) with preview, batched import with a progress bar, and an overwrite option.
* Added `wp wd-seo import yoast [--dry-run] [--overwrite] [--post-type=<type>]`.
* Yoast data is only read, never modified or deleted. Existing WD SEO values are kept unless overwrite is chosen. Yoast variables without a WD SEO equivalent are reported and not imported.
* Old Yoast sitemap URLs such as /post-sitemap.xml and /category-sitemap.xml now redirect to the matching core wp-sitemap URLs when Yoast is inactive.
* Added an Install in one minute section to README.md and a switch-from-Yoast recipe for agents in AGENTS.md.

= 0.5.4 =
* Removed the redundant inline preview under SEO Title in the post meta box; the live search preview at the top and the character counts remain.
* Added help notes with links to official documentation to the post SEO meta box and term SEO fields.
* Moved the Check PageSpeed link below the search preview and styled it as a small secondary button.

= 0.5.3 =
* Replaced the personal name in both README screenshots with wilderness.dev.

= 0.5.2 =
* Added help notes with links to official documentation to the AI & llms.txt settings tab.
* Added Fill from site controls that generate llms.txt suggestions from public content, saved only when you save settings.
* Populate empty llms.txt settings with suggestions on first activation.
* Standardized plugin attribution to wilderness.dev.

= 0.5.1 =
* Fixed PageSpeed Insights requests with an API key returning only the SEO score. Requests now include all four categories and properly encode the target URL, including URLs with query strings.

= 0.5.0 =
* Fixed manual PageSpeed checks hanging on sites with `DISABLE_WP_CRON`: manual runs now execute mobile and desktop sequentially via direct REST calls instead of waiting on background WP-Cron, with stale-pending expiry and structured `WP_DEBUG` logging.
* Added clear admin-facing error classification for PageSpeed timeouts, connection failures, quota limits (HTTP 429), API key/permission errors (HTTP 403), invalid JSON, and REST/nonce handoff failures.
* Security hardening: added `JSON_HEX_TAG | JSON_HEX_AMP` to JSON-LD output; excluded password-protected and non-published posts from `/llms.txt`, `/llms-full.txt`, and Markdown endpoints (preventing cache poisoning); added `X-Content-Type-Options: nosniff` on Markdown/plain responses; fixed object-level authorization in `wd-seo/preview-markdown` ability; enforced explicit PageSpeed opt-in and same-host URL validation; tightened term capability checks to `edit_term`; and fixed `wd-seo/audit-rebuild` batch-size argument order.
* Updated `uninstall.php` to clean up all `_wd_seo_*` post meta and term meta in addition to options, transients, and the custom index table.
* Full WordPress Coding Standards (WPCS) and Plugin Check compliance, hook/function docblocks, GPLv2+ `LICENSE`, `README.md`, and `CHANGELOG.md`.

= 0.4.3 =
* Stack checkbox groups with long, sentence-style labels one per line on every settings tab; short post type and taxonomy pickers remain inline rows.
* Move Titles & Meta "Default noindex" checkboxes back beside their template fields, vertically centered with the input.

= 0.4.2 =
* Use one consistent left-aligned, wrapping layout for checkbox groups across all settings tabs, with slug pills placed close to their labels.

= 0.4.1 =
* Added "Include post types" to the AI & llms.txt tab to choose which public post types appear in /llms.txt and /llms-full.txt. Posts and pages remain the default.
* Exposed the selection in WP-CLI, the settings abilities, and the wd_seo_llms_post_types filter.

= 0.4.0 =
* Scale architecture for large sites (tested at 20,000+ posts): custom `{prefix}wd_seo_index` table, batched rebuilds, incremental updates, indexed `NOT EXISTS` sitemap exclusions, and capped/auto-cached `/llms.txt` and `/llms-full.txt`.

= 0.3.2 =
* Show a saved PageSpeed API key as a masked placeholder with its last four characters, and align the Remove saved key checkbox.

= 0.3.1 =
* PageSpeed tracking limited to the homepage; post meta box links to full report; added front-end admin bar SEO menu.

= 0.3.0 =
* Optional PageSpeed Insights scores on the Audit tab, with WP-Cron scheduling, WP-CLI, and Abilities API.

= 0.2.1 =
* Token chips in title template fields with drag/keyboard editing and unbranded SEO admin labels.

= 0.1.0 =
* Initial release.
