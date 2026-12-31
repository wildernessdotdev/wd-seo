# WD SEO

Lean, standard WordPress SEO plugin by [wilderness.dev](https://wilderness.dev) — modern search engine essentials plus `/llms.txt`, Markdown endpoints, a scalable SEO audit index, WP-CLI, REST meta, and WordPress Abilities API support for MCP.

No upsells, no dashboard widgets, no admin notices, and no external API calls unless explicitly enabled.

## Install in one minute

With WP-CLI, from the WordPress root:

```bash
wp plugin install https://github.com/wildernessdotdev/wd-seo/releases/latest/download/wd-seo.zip --activate
wp wd-seo import yoast --dry-run
wp wd-seo import yoast
wp plugin deactivate wordpress-seo
```

The dry run shows what will be imported and lists anything that cannot be converted. Skip the two import lines if the site does not use Yoast SEO.

Without WP-CLI, download `wd-seo.zip` from the [latest release](https://github.com/wildernessdotdev/wd-seo/releases/latest), go to **Plugins → Add New → Upload Plugin**, upload it, and activate **WD SEO**. Then use **Settings → SEO → Audit → Import from Yoast SEO** to preview and run the import, and deactivate Yoast SEO.

Yoast's data is only read, never changed or deleted, so switching back is easy: reactivate Yoast SEO and deactivate WD SEO.

AI agents can follow the step-by-step recipe in [AGENTS.md](AGENTS.md).

## Our promise

WD SEO has no setup wizard, no upsells, no accounts, and no telemetry. Nothing leaves your site except the optional PageSpeed Insights request to Google, and only when you enable it. That request sends your homepage URL and, if you saved one, your PageSpeed API key. The health check makes loopback requests to your own site only.

More WP-CLI commands:

```bash
wp wd-seo check
wp wd-seo info --format=json
wp wd-seo settings export --file=wd-seo-settings.json
wp wd-seo settings import wd-seo-settings.json --dry-run
wp wd-seo cleanup yoast --dry-run
```

Use wp wd-seo check for health checks before and after a switch. Use wp wd-seo settings export and wp wd-seo settings import to copy settings between sites; secrets such as the PageSpeed API key are left out. wp wd-seo cleanup yoast is an optional last step after Yoast is deactivated: it backs up Yoast data, verifies the backup, and deletes it only with --yes. Restore a backup with wp wd-seo cleanup yoast --restore=<backup>.

## Features

- **Titles & Meta Descriptions**: Per-site, per-post-type, per-taxonomy, and per-item overrides with inline token chips and live previews.
- **Canonicals & Robots**: Clean canonical URLs and robots directives (`noindex`/`nofollow`, `max-snippet`, `max-image-preview`, `max-video-preview`).
- **Open Graph & X/Twitter Cards**: Clean social tags with featured image and site icon fallbacks.
- **Lean JSON-LD Schema Graph**: `WebSite`, `Organization`/`Person`, `WebPage`, `BreadcrumbList`, and `Article` (with `text/markdown` `MediaObject` encoding).
- **Core XML Sitemaps**: Extends WordPress core `wp-sitemap.xml` with per-post-type, per-taxonomy, per-post, and per-term exclusions, automatic `noindex` exclusion, and optional `/sitemap_index.xml` redirect.
- **AI-Agent Layer**: Serves `/llms.txt`, `/llms-full.txt`, and Markdown copies (`.md` URLs, `?format=markdown`, `Accept: text/markdown`) advertised via HTML `<link>` and HTTP `Link` headers.
- **Scalable SEO Audit Index**: Custom `{prefix}wd_seo_index` table with batched rebuilds and incremental updates for fast missing/duplicate title and description checks on 20,000+ post sites.
- **Optional PageSpeed Insights (Opt-In)**: Off by default. When enabled under **Settings → SEO → Audit**, checks homepage Performance, Accessibility, Best Practices, and SEO scores on mobile and desktop via Google PageSpeed Insights API v5 (with optional API key, direct manual runs, weekly/monthly WP-Cron schedule, and clear error diagnostics).
- **Yoast SEO Importer**: Copies Yoast titles, descriptions, canonicals, robots, social overrides, term SEO, and site settings into WD SEO from **Settings → SEO → Audit** or `wp wd-seo import yoast [--dry-run] [--overwrite] [--post-type=<type>]`, without modifying Yoast data. Old Yoast sitemap URLs redirect to the matching core sitemaps once Yoast is inactive.
- **Developer & Agent Controls**: Full WP-CLI (`wp wd-seo`), REST `register_meta` (`show_in_rest`), and WordPress Abilities API registrations for MCP Adapter.

## Screenshots

### Titles & Meta with inline token chips
![WD SEO Titles & Meta settings](.github/screenshots/settings-titles.svg)

### AI & llms.txt settings
![WD SEO AI & llms.txt settings](.github/screenshots/settings-ai.svg)

## Installation

1. Download the latest `wd-seo-x.y.z.zip` from the [Releases](https://github.com/wildernessdotdev/wd-seo/releases) page.
2. In WordPress admin, go to **Plugins → Add New → Upload Plugin**, upload the zip, and click **Install Now**.
3. Activate **WD SEO**.
4. Configure defaults under **Settings → SEO**.

Or install via WP-CLI:

```bash
wp plugin install https://github.com/wildernessdotdev/wd-seo/releases/latest/download/wd-seo.zip --activate
```

## Requirements

- WordPress 6.6 or later (tested up to 7.2)
- PHP 8.0 or later

## External Services

WD SEO makes **no external API calls by default**. If you explicitly opt in to PageSpeed Insights scores under **Settings → SEO → Audit**, your site's public homepage URL (and optional Google API key) is sent to `https://www.googleapis.com/pagespeedonline/v5/runPagespeed`. See `readme.txt` for full privacy and terms links.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
