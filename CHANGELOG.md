# Changelog

All notable changes to WD SEO are documented in this file.

## [0.8.0] - 2027-01-02
### Added
- Front-end filters for themes and plugins: `wd_seo_title` (document title, and og:title / twitter:title unless a social title is set), `wd_seo_description` (meta description, and og:description / twitter:description unless set), `wd_seo_canonical` (canonical and og:url), `wd_seo_og_title`, `wd_seo_og_description`, and `wd_seo_robots` (wp_robots directives after WD SEO sets them).
- `%%term_hierarchy%%` title token for taxonomy archives: the term's ancestors and the term, joined with the title separator (for example "Axiom - Crave"), matching Yoast SEO.

### Changed
- The Yoast importer converts Yoast's `%%term_hierarchy%%` variable, so term titles that use it are imported instead of reported as unconvertible.

## [0.7.0] - 2026-12-31
### Added
- wp wd-seo info [--format=json|table] and REST GET wd-seo/v1/info (manage_options), listing commands and flags, settings with type, default, and allowed values, and template variables.
- wp wd-seo settings export [--file=<path>] and wp wd-seo settings import <file> [--dry-run], with schema validation, a diff, and secrets excluded.
- wp wd-seo check [--format=json|table] and REST GET wd-seo/v1/check. Public responses contain only id and status and are cached for five minutes.
- wp wd-seo cleanup yoast [--dry-run] [--yes] [--restore=<backup>], with a verified JSON backup in uploads/wd-seo-backups/.
- IDEAS.md, noting exact-path redirects with import from Rank Math/Yoast are not planned because sites use Redirection.
- A short promise in README.md and readme.txt: no setup wizard, upsells, accounts, or telemetry.
- Health check title_tag now uses the homepage output from the same request as duplicate_head_tags, and treats block themes as supporting the document title. info lists separate, accurate arguments for settings export and settings import.

## [0.6.0] - 2026-12-31
### Added
- Yoast SEO importer. An Import from Yoast SEO section on Settings → SEO → Audit appears when Yoast data exists, with Preview import, a batched import with a progress bar, and an overwrite checkbox.
- `wp wd-seo import yoast [--dry-run] [--overwrite] [--post-type=<type>]` with a summary table and progress bar.
- Imports post and term titles, descriptions, canonicals, noindex/nofollow, and social overrides, plus site settings: separator, post type and taxonomy title templates, a static front page title, Twitter site and card, social profiles, and organization/person schema type.
- Converts Yoast variables (`sitename`, `sitedesc`, `sep`, `title`, `term_title`) to WD SEO tokens and reports values it cannot convert instead of importing them.
- Redirects old Yoast sitemap URLs such as /post-sitemap.xml and /category-sitemap.xml to the matching core wp-sitemap URLs when Yoast is inactive.
- README Install in one minute section, and AGENTS.md rewritten with a step-by-step switch-from-Yoast recipe and rollback steps.

### Notes
- Yoast data is only read, never modified or deleted. Existing WD SEO values are kept unless overwrite is chosen. Primary categories, focus keyphrases, and scores are not imported.

## [0.5.4] - 2026-12-31
### Added
- Help notes with links to official documentation in the post SEO meta box and term SEO fields.

### Changed
- Removed the redundant inline preview under SEO Title in the post meta box, keeping the live top preview and character counts. Term and template fields without a top preview retain their inline preview.
- Moved the Check PageSpeed link below the search preview, above SEO Title, and styled it as a small secondary button.

## [0.5.3] - 2026-12-31
### Changed
- Replaced the personal name in both README screenshots with wilderness.dev and bumped the plugin version.

## [0.5.2] - 2026-12-31
### Added
- **AI & llms.txt help**: Added short help notes with links to the official llms.txt specification and Google Search Central.
- **Fill from site**: Added per-field and fill-all controls that generate llms.txt suggestions from public content through an administrator-only REST endpoint. Suggestions are saved only when settings are saved. First activation populates empty fields.

### Changed
- Standardized plugin attribution to wilderness.dev.

## [0.5.1] - 2026-12-31
### Fixed
- **PageSpeed Insights scores**: Fixed requests with an API key dropping all but the SEO category, leaving Performance, Accessibility, and Best Practices without scores. Category parameters are now appended after the API key is added, and the target URL is properly encoded.

## [0.5.0] - 2026-12-31
### Fixed
- **PageSpeed Insights manual runs**: Switched manual "Run again" checks from WP-Cron queueing (which stalled on hosts with `DISABLE_WP_CRON`) to sequential synchronous REST calls (mobile then desktop), with stale-pending TTL expiry (15 minutes).
- **PageSpeed diagnostics**: Added `WP_DEBUG`-gated `error_log()` logging (without ever logging API keys) and clear inline admin status messages distinguishing timeouts, connection/no-response errors, quota limits (HTTP 429), API key/permission errors (HTTP 403), invalid JSON, and JS/REST handoff errors (nonce/auth, 404, non-JSON, network).
- **Audit rebuild ability**: Fixed `wd-seo/audit-rebuild` passing a boolean as `$batch_size` to `WD_SEO_Index::start_rebuild()`.

### Security
- Added `JSON_HEX_TAG | JSON_HEX_AMP` to JSON-LD `wp_json_encode()` output to prevent `</script>` breakout XSS.
- Excluded password-protected and non-published posts from `/llms.txt`, `/llms-full.txt`, and Markdown endpoints (`has_password => false` + explicit `post_password` / `post_status` checks), preventing leakage and public transient cache poisoning.
- Added `X-Content-Type-Options: nosniff` header on Markdown and plain-text responses.
- Enforced per-post authorization in `wd-seo/preview-markdown` ability so lower-privileged roles cannot read private, draft, or password-protected posts.
- Enforced explicit PageSpeed opt-in (`pagespeed_enabled`) and same-host HTTP(S) URL validation across `WD_SEO_PageSpeed::run()`, REST, and Abilities, using `wp_safe_remote_get()`.
- Updated term meta `auth_callback`, admin save handler, and term abilities to check `edit_term` capability.
- Filtered `wd-seo/update-sitemap-config` ability inputs to sitemap option keys only.

### Changed
- Updated `uninstall.php` to delete all `_wd_seo_*` post meta and term meta entries alongside options, transients, and the custom index table.
- Brought all PHP files to 0 errors and 0 warnings under WordPress Coding Standards (`phpcs --standard=WordPress`), added missing hook docblocks, and passed WordPress Plugin Check.
- Added `LICENSE` (GPL-2.0-or-later), `README.md`, `CHANGELOG.md`, and `== External services ==` disclosure in `readme.txt`.

## [0.4.3] - 2026-12-28
- Stack long-label checkbox groups one per line and restore Titles & Meta "Default noindex" checkbox beside template fields.

## [0.4.2] - 2026-12-28
- Consistent left-aligned wrapping checkbox layout across all settings tabs.

## [0.4.1] - 2026-12-28
- Selectable public post types for `/llms.txt` and `/llms-full.txt` in admin, WP-CLI, and Abilities API.

## [0.4.0] - 2026-12-28
- Scale architecture for 20,000+ post sites: custom `{prefix}wd_seo_index` table, batched rebuilds, incremental updates, indexed `NOT EXISTS` sitemap exclusions, and capped/auto-cached `/llms.txt` and `/llms-full.txt`.

## [0.3.2] - 2026-12-28
- Masked PageSpeed API key placeholder and aligned remove-key checkbox.

## [0.3.1] - 2026-12-28
- Homepage-only PageSpeed tracking, post meta box report link, and front-end admin bar SEO menu.

## [0.3.0] - 2026-12-28
- Optional PageSpeed Insights scores on the Audit tab, with WP-Cron scheduling, WP-CLI, and Abilities API.

## [0.2.1] - 2026-12-28
- Inline token chips for title template fields and unbranded SEO admin labels.

## [0.1.0] - 2026-12-28
- Initial working release.
