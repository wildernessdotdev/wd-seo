# WD SEO — Agent Operating Guide

WD SEO (`wd-seo`) is designed to be controlled end-to-end by AI agents via **WP-CLI**, the **WordPress Abilities API (MCP Adapter)**, and the **WordPress REST API**.

## 1. WP-CLI Commands (`wp wd-seo`)

### Site Settings
```bash
wp wd-seo site get
wp wd-seo site get home_description
wp wd-seo site set home_description "Field notes on running WordPress with AI."
wp wd-seo site set title_separator pipe
```

### Post / Page / CPT SEO
```bash
wp wd-seo post get 41
wp wd-seo post set 41 \
  --title="Custom SEO Title" \
  --description="Concise 140-char meta description." \
  --canonical="https://example.com/custom/" \
  --noindex=0 \
  --sitemap-exclude=0
```

### Taxonomy Term SEO
```bash
wp wd-seo term get 2
wp wd-seo term set 2 --title="Field Notes" --description="Notes from real WordPress work."
```

### Post Type (CPT) Defaults
```bash
wp wd-seo cpt get post
wp wd-seo cpt set post --title-template="%%title%% %%sep%% %%sitename%%" --noindex=0 --sitemap-exclude=0
```

### Sitemap Include / Exclude
```bash
wp wd-seo sitemap status
wp wd-seo sitemap exclude post 43
wp wd-seo sitemap include post 43
wp wd-seo sitemap exclude term 5
wp wd-seo sitemap exclude post_type attachment
wp wd-seo sitemap exclude taxonomy post_format
```

### `llms.txt`, `llms-full.txt`, and Markdown
```bash
wp wd-seo llms regenerate
wp wd-seo llms preview
wp wd-seo llms preview --full
wp wd-seo llms types
wp wd-seo llms types post,page,tpd_recipe
wp wd-seo llms types none
wp wd-seo site get llms_post_types
wp wd-seo site set llms_post_types post,page,tpd_recipe
wp wd-seo markdown preview let-the-ai-drive-wp-cli
wp wd-seo markdown preview 41
```

`llms_post_types` controls both `/llms.txt` and `/llms-full.txt`. It accepts registered public post types except attachments, defaults to posts and pages, and can be empty. Saving it clears both llms caches. Default limits remain 500 items per type for `/llms.txt` and 50 items total for `/llms-full.txt`; when custom post types are included, the full-text limit is shared across the selected types. Individual `.md` copies remain controlled independently by `markdown_post_types` and `wd_seo_markdown_post_types`. Custom types without Markdown copies link to their normal permalinks.

### PageSpeed scores

wp wd-seo speed status
wp wd-seo speed run https://example.com/ --strategy=mobile
wp wd-seo speed run https://example.com/ --strategy=desktop

speed status returns JSON with enabled, schedule, whether an API key is saved, next scheduled run, and latest mobile/desktop results. speed run calls PageSpeed Insights and stores compact scores. Omit the URL to use the homepage. Pass a URL for an ad-hoc run. Scheduled checks cover only the homepage, mobile and desktop. The feature is optional and off by default.

### SEO Audit (Indexed)
```bash
wp wd-seo audit
wp wd-seo audit --rebuild
wp wd-seo audit --rebuild --batch-size=150 --format=summary
wp wd-seo audit --post-type=post,page --limit=50
```
Reads from the stored `{prefix}wd_seo_index` table (updated incrementally on post/term saves and rebuilt in batches via `--rebuild`, WP-Cron, or the Audit tab UI). Returns JSON with `index`, `summary`, `missing_titles`, `missing_descriptions`, `duplicate_titles`, `duplicate_descriptions`, and `noindex_posts`.

---

## 2. WordPress Abilities API (MCP Adapter 0.7.4)

Category: `wd-seo`. Every ability includes typed JSON input/output schemas, capability checks, and `annotations` (`readonly`, `destructive`, `idempotent`) with `public: true`, `show_in_rest: true`, and `mcp.public: true`.

| Ability | Mode | Capability | Purpose |
|---|---|---|---|
| `wd-seo/get-site-settings` | readonly | `manage_options` | Read all or one site option |
| `wd-seo/update-site-settings` | write | `manage_options` | Update global WD SEO options, including `llms_post_types` |
| `wd-seo/get-post-seo` | readonly | `edit_post` | Read post meta + resolved title/description |
| `wd-seo/update-post-seo` | write | `edit_post` | Update post SEO fields |
| `wd-seo/get-term-seo` | readonly | `manage_categories` | Read term meta + resolved title/description |
| `wd-seo/update-term-seo` | write | `manage_categories` | Update term SEO fields |
| `wd-seo/get-sitemap-config` | readonly | `manage_options` | Read sitemap status & exclusions |
| `wd-seo/update-sitemap-config` | write | `manage_options` | Update sitemap exclusions |
| `wd-seo/preview-llms` | readonly | `edit_posts` | Preview `/llms.txt` or `/llms-full.txt` (`{ "full": true }`) |
| `wd-seo/regenerate-llms` | write | `manage_options` | Flush and regenerate llms caches |
| `wd-seo/preview-markdown` | readonly | `edit_posts` | Preview Markdown by `post_id` or `slug` |
| `wd-seo/audit` | readonly | `edit_posts` | Read stored missing/duplicate title & description audit from the SEO index |
| `wd-seo/audit-rebuild` | write | `manage_options` | Queue (`mode: "queue"`) or run (`mode: "sync"`) a batched audit index rebuild |
| `wd-seo/speed-status` | readonly | `manage_options` | Read stored PageSpeed scores and schedule |
| `wd-seo/speed-run` | write | `manage_options` | Run PageSpeed Insights and store compact scores |

---

## 3. REST API Meta Keys

All SEO fields are registered via `register_post_meta()` and `register_term_meta()` with `show_in_rest => true` and capability-checked `auth_callback`. Agents can set SEO fields in the same request that creates or updates a post/page/term:

| Meta Key | Type | Description |
|---|---|---|
| `_wd_seo_title` | string | Custom SEO title override |
| `_wd_seo_description` | string | Custom meta description override |
| `_wd_seo_canonical` | string | Custom canonical URL |
| `_wd_seo_noindex` | boolean | Robots noindex flag |
| `_wd_seo_nofollow` | boolean | Robots nofollow flag |
| `_wd_seo_og_title` | string | Custom Open Graph title |
| `_wd_seo_og_description` | string | Custom Open Graph description |
| `_wd_seo_og_image` | string | Custom Open Graph image URL |
| `_wd_seo_sitemap_exclude` | boolean | Exclude from XML sitemap |

### Example REST Create Call
```json
POST /wp-json/wp/v2/posts
{
  "title": "Running WP-CLI Safely",
  "status": "publish",
  "content": "...",
  "meta": {
    "_wd_seo_title": "Running WP-CLI Safely - My Site",
    "_wd_seo_description": "Practical guardrails for running WP-CLI with AI agents.",
    "_wd_seo_noindex": false
  }
}
```

---

## 4. Extending `/llms.txt` From Other WD Plugins

WD SEO owns `/llms.txt`. Other WD plugins (such as WD Forms) can add documentation or endpoint links without touching core routes:

```php
add_filter( 'wd_seo_llms_links', function ( $links ) {
	$links[] = array(
		'title'       => 'WD Forms API',
		'url'         => home_url( '/wd-forms/docs.md' ),
		'description' => 'Form submission schema and endpoints.',
		'section'     => 'Forms', // Optional; defaults to "Additional documentation".
	);
	return $links;
} );
```

Additional hooks:
- `wd_seo_llms_post_types` — Change which public post types appear in `/llms.txt` and `/llms-full.txt`.
- `wd_seo_llms_intro_links` — Append bullet lines under "How to read this site as an agent".
- `wd_seo_llms_sections` — Append custom `array( 'heading' => '## ...', 'lines' => array( '- ...' ) )` sections.
- `wd_seo_llms_full_intro` — Prepend extra intro lines in `/llms-full.txt`.
- `wd_seo_llms_txt` / `wd_seo_llms_full_txt` — Filter final generated strings.
- `wd_seo_schema_graph` — Filter the JSON-LD `@graph` array.

## Admin token fields

Title template inputs are progressively enhanced into token chips. The underlying input still stores the token string, so WP-CLI, REST, and abilities are unchanged. Without JavaScript the plain text input is shown. Admin labels for the Settings submenu, post meta box, and term section are SEO; the settings page heading is WD SEO.
