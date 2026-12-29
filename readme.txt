=== WD SEO ===
Contributors: wildernessdev
Tags: seo, llms.txt, markdown, schema, sitemap, wp-cli, mcp
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.4.3
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Lean, standard WordPress SEO by WD — modern search engine essentials plus /llms.txt, Markdown endpoints, WP-CLI, REST meta, and Abilities API.

== Description ==

WD SEO is a lean, standard WordPress SEO plugin built by Wilderness Dev (WD). It keeps only what Google, Bing, DuckDuckGo, and Brave actually use today, and adds first-class AI-agent support without upsells, notices, dashboard widgets, readability scores, or admin bar clutter.

= What is included =
* **Titles & Meta Descriptions**: Per-site, per-post-type, per-taxonomy, and per-item overrides with clean fallbacks.
* **Canonicals & Robots**: Clean canonical URLs and robots directives (noindex/nofollow + max-snippet/max-image-preview/max-video-preview).
* **Open Graph & X/Twitter Cards**: Clean social tags with featured image and site icon fallbacks.
* **Lean JSON-LD Schema Graph**: WebSite, Organization/Person, WebPage, BreadcrumbList, and Article (with text/markdown encoding MediaObject).
* **XML Sitemap Controls**: Built on WordPress core wp-sitemap.xml with per-post-type, per-taxonomy, per-post, and per-term exclusions, automatic noindex exclusion, and optional /sitemap_index.xml redirect.
* **AI-Agent Layer**: Generates /llms.txt and /llms-full.txt, serves Markdown copies (.md URLs, ?format=markdown, Accept: text/markdown), and advertises them via HTML <link> and HTTP Link headers.
* **Plugin Extensibility**: Other WD plugins (such as WD Forms) can append links to /llms.txt via the `wd_seo_llms_links`, `wd_seo_llms_intro_links`, and `wd_seo_llms_sections` filters.
* **Agent Controls**: Full WP-CLI (`wp wd-seo`), REST API (`register_meta` with `show_in_rest`), and WordPress Abilities API registrations for MCP Adapter.

== Filters ==

* `wd_seo_llms_links` — Append structured links (`title`, `url`, `description`, optional `section`) to `/llms.txt`.
* `wd_seo_llms_intro_links` — Append bullet lines under "How to read this site as an agent" in `/llms.txt`.
* `wd_seo_llms_sections` — Append custom sections (`heading`, `lines`) before `## Optional`.
* `wd_seo_llms_full_intro` — Prepend extra intro lines in `/llms-full.txt`.
* `wd_seo_llms_txt` / `wd_seo_llms_full_txt` — Filter final generated text.
* `wd_seo_schema_graph` — Filter the JSON-LD `@graph` array.
* `wd_seo_markdown_post_types` — Filter post types exposing Markdown endpoints.

== Changelog ==

= 0.4.3 =
* Stack checkbox groups with long, sentence-style labels one per line on every settings tab; short post type and taxonomy pickers remain inline rows.
* Move Titles & Meta "Default noindex" checkboxes back beside their template fields, vertically centered with the input.

= 0.4.2 =
* Use one consistent left-aligned, wrapping layout for checkbox groups across all settings tabs, with slug pills placed close to their labels.

= 0.4.1 =
* Added "Include post types" to the AI & llms.txt tab to choose which public post types appear in /llms.txt and /llms-full.txt. Posts and pages remain the default.
* Exposed the selection in WP-CLI, the settings abilities, and the wd_seo_llms_post_types filter. Existing limits and independent Markdown settings are unchanged.

= 0.4.0 =
* Scale architecture for large sites (tested at 20,000+ posts).
* Added custom `{prefix}wd_seo_index` database table (dbDelta, versioned, dropped on uninstall) for instant audit reads and indexed duplicate title/description detection.
* Added batched index rebuilding via WP-Cron, REST/AJAX progress bar on the Audit tab, `wp wd-seo audit --rebuild` CLI progress bar, and `wd-seo/audit-rebuild` ability.
* Added incremental index updates on post save/delete/trash/status changes and term create/edit/delete.
* Replaced unbounded sitemap exclusion queries with indexed `NOT EXISTS` SQL subqueries on postmeta/termmeta.
* Capped `/llms.txt` (default 500 posts), `/llms-full.txt` (default 50 items), and Markdown posts-page listings with configurable settings/filters and automatic transient caching on sites with >100 published items.


= 0.3.2 =
* Show a saved PageSpeed API key as a masked placeholder with its last four characters, and remove the separate Saved label.
* Align the Remove saved key checkbox on the same row as the API key field, wrapping on narrow screens.

= 0.3.1 =
* PageSpeed tracking is limited to the homepage, mobile and desktop. The URL list setting was removed.
* The post SEO box no longer queues PageSpeed runs. It shows a small Check PageSpeed link to the full report.
* Added a front-end admin bar SEO menu for users who can edit the current post or term, and for administrators on other views. It links to Check PageSpeed, Edit SEO, and SEO settings.
* The admin bar node can be disabled with the wd_seo_admin_bar_enabled filter.
* Upgrade cleanup removes queued per-URL PageSpeed jobs, stored results for non-home URLs, and the old URL list option.
* The API key help text notes that keyless requests share Google's quota and are often rate limited, and links to Get a free API key.


= 0.3.0 =
* Optional PageSpeed Insights scores, off by default, configured on the Audit tab.
* Runs the PageSpeed Insights API v5 for performance, accessibility, best practices, and SEO, on mobile and desktop.
* Optional API key stored separately and never printed in the settings form.
* WP-Cron schedule of weekly, monthly, or off. Jobs are queued one URL and strategy at a time.
* Stores the latest compact result and the last 6 runs per URL and strategy, with autoload off.
* Audit tab Performance section and post meta box scores, with Run again / Run now and a link to the full report.
* WP-CLI: wp wd-seo speed run and wp wd-seo speed status.
* Abilities: wd-seo/speed-status and wd-seo/speed-run.

= 0.2.1 =
* Title template fields show tokens as inline chips, with click or drag insertion from the token palette.
* Chips inside a field can be dragged to reorder, removed with a small x button, or removed by dragging them out of the field.
* Keyboard support: Backspace or Delete removes a focused chip, and arrow keys move the caret between chips and text.
* Token spacing is normalized automatically, and the saved value remains the plain token template.
* The same token field is used for the homepage title override, post type and taxonomy templates, the post SEO title, and the term SEO title.
* Admin labels are unbranded: the Settings submenu, post meta box, and term section say SEO. The settings page heading remains WD SEO.

= 0.1.0 =
* Initial working prototype release.
* Titles, meta descriptions, canonicals, robots, Open Graph, X cards, and lean JSON-LD @graph.
* Core wp-sitemap.xml filtering and /sitemap_index.xml redirect.
* /llms.txt, /llms-full.txt, and .md / ?format=markdown / Accept: text/markdown endpoints.
* Clean native Settings -> WD SEO admin UI, post meta box, and term edit fields.
* WP-CLI (`wp wd-seo`), REST `register_meta`, and Abilities API registrations.
