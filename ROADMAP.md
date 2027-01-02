# WD SEO Roadmap

Lean, standard, agent-friendly WordPress SEO plugin by wilderness.dev (`wd-seo`).

## Ideas
- Import tool for The SEO Framework meta keys (`wp wd-seo import tsf`).
- Block Editor sidebar panel (Document Setting Panel) alongside the classic meta box.
- Optional `robots.txt` editor tab (or hookable AI-crawler rules preset).
- Automatic social image card generator fallback (or WP Media Library picker button for OG image URLs).
- Search Console / Analytics feedback loop helper ability (accepting CTR/impression data to flag pages needing title/description rewrites).
- Per-post `llms.txt` exclude checkbox.

## Planned
- PHPCS / WPCS automated check in CI and release zip packaging script.
- WooCommerce product schema support (only when WooCommerce is active).
- Breadcrumb block or shortcode backed by the same BreadcrumbList logic.

## Done

- **v0.8.0**: front-end filters for title, description, canonical, Open Graph and robots, and the %%term_hierarchy%% token, which the Yoast importer now converts.
- **v0.7.0**: info, settings export/import, health check, and optional Yoast cleanup commands.
- **v0.6.0**: Yoast SEO importer in admin (Audit tab) and WP-CLI, Yoast sitemap redirects, install and agent docs.
- **v0.5.4**: Help notes for post and term SEO fields; moved and restyled the Check PageSpeed button.
- **v0.5.3**: Replaced the personal name in both README screenshots with wilderness.dev.
- **v0.5.2**: AI & llms.txt help notes and Fill from site suggestions.
- **v0.5.0**: Fixed PageSpeed manual runs (direct sequential REST execution + structured WP_DEBUG logging + clear error classification), full security hardening pass, WPCS/Plugin Check compliance, uninstall meta cleanup, and public release prep (LICENSE, README.md, CHANGELOG.md, screenshots).
- **v0.4.3**: Stack long-label checkbox groups and restore Default noindex beside Titles & Meta fields.
- **v0.4.2**: Consistent left-aligned checkbox groups across all settings tabs.
- **v0.4.1**: Selectable public post types for llms.txt and llms-full.txt, in admin, WP-CLI, and abilities.
- **v0.4.0**: Scale pass for 20k+ post sites: custom `{prefix}wd_seo_index` audit table with batched WP-Cron/AJAX/CLI rebuilds and incremental updates, indexed `NOT EXISTS` sitemap exclusions, bounded & auto-cached `/llms.txt` / `/llms-full.txt`, and bounded Markdown archive rendering.
- **v0.3.2**: Masked PageSpeed API key placeholder and aligned remove-key checkbox.
- **v0.3.1**: PageSpeed tracks only the homepage. Post box links to the full report. Front-end admin bar SEO menu.
- **v0.3.0**: Optional PageSpeed Insights scores on the Audit tab and post SEO meta box, with WP-Cron scheduling, WP-CLI, and abilities.
- **v0.2.1**: Token chips in title template fields (insert, reorder, remove button, drag out, keyboard), with unchanged token storage. Settings submenu, post meta box, and term heading labeled SEO.
- **v0.1.0**: Core SEO head tags (titles, descriptions, canonicals, robots, OG/X cards, lean JSON-LD @graph).
- **v0.1.0**: Core `wp-sitemap.xml` filtering (post types, taxonomies, single posts/terms, noindex respect, `/sitemap_index.xml` alias).
- **v0.1.0**: AI-agent layer (`/llms.txt`, `/llms-full.txt`, `.md` / `?format=markdown` / `Accept: text/markdown`, `Link` headers, `wd_seo_llms_links` filter).
- **v0.1.0**: Clean native admin UI (Redirection style benchmark), post meta box, and term edit fields.
- **v0.1.0**: WP-CLI (`wp wd-seo`), REST `register_meta` (`show_in_rest`), and WordPress Abilities API registrations for MCP Adapter 0.7.4.
