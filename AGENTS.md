# WD SEO agent guide

## Switch a site from Yoast SEO to WD SEO

For an AI agent with WP-CLI access to the site. Run these from the WordPress root. Yoast data is only read, never changed or deleted.

1. **Check requirements.** WD SEO needs WordPress 6.6+ and PHP 8.0+. Stop and report if either is older.
   ```
   wp core version
   wp eval 'echo PHP_VERSION;'
   wp plugin list --name=wordpress-seo --fields=name,status,version
   ```
2. **Save the "before" head tags.** Fetch the homepage, a few posts, a page, and a category or tag archive, and record the title, meta description, canonical, robots, and Open Graph tags.
3. **Install and activate WD SEO.** It can run alongside Yoast while you import.
   ```
   wp plugin install https://github.com/wildernessdotdev/wd-seo/releases/latest/download/wd-seo.zip --activate
   wp plugin list --name=wd-seo --fields=name,status,version
   ```
   Confirm the status is active.
4. **Dry-run the import.** Nothing is written.
   ```
   wp wd-seo import yoast --dry-run
   ```
   The table lists posts, terms, and site settings, with fields to import and fields skipped because WD SEO already has a value. Report every "Not imported, cannot convert" warning (a Yoast variable with no WD SEO token) and every "Not mapped" line (for example primary categories, and author, date, search, and 404 title templates).
5. **Run the import.**
   ```
   wp wd-seo import yoast
   ```
   Add --overwrite to replace WD SEO values that are already set. Add --post-type=<type> to import only posts of one type; site settings and terms are skipped in that case.
   The same import is available in wp-admin under Settings → SEO → Audit → Import from Yoast SEO, which appears only when Yoast data exists.
6. **Switch over.** Deactivate Yoast, then fetch the same URLs again and compare the head tags with step 2.
   ```
   wp plugin deactivate wordpress-seo
   ```
   Titles, descriptions, canonicals, and robots should match, apart from robots directives WD SEO always adds (max-snippet, max-image-preview, max-video-preview). Known differences: WD SEO does not fall back to the first image in the content for Open Graph, JSON-LD has a different shape, and Yoast's Twitter "Written by" and reading-time labels are not output. Report any other difference.
   While Yoast is inactive, old Yoast sitemap URLs such as /post-sitemap.xml and /category-sitemap.xml redirect (301) to the matching core wp-sitemap URLs, and /sitemap_index.xml redirects to /wp-sitemap.xml.

## Pre-flight, multi-site setup, and optional cleanup

1. **Pre-flight.** Run wp wd-seo check, or wp wd-seo check --format=json, before switching. Each row has an id, a status of pass, warn, or fail, a message, and a fix hint. Report every warn and fail. The same checks are at GET /wp-json/wd-seo/v1/check: administrators get full detail, and public callers get only id and status.
2. **See what WD SEO supports.** wp wd-seo info --format=json lists every wp wd-seo command and its flags, every setting with its type, default, and allowed values, and the title template variables. The REST twin is GET /wp-json/wd-seo/v1/info and requires manage_options.
3. **Copy settings between sites.** On the source site run wp wd-seo settings export --file=wd-seo-settings.json. On the target site run wp wd-seo settings import wd-seo-settings.json --dry-run, review the diff and any unknown or invalid keys, then run wp wd-seo settings import wd-seo-settings.json. Secrets such as the PageSpeed API key are never exported or imported.
4. **Optional last step: remove leftover Yoast data.** Only after Yoast is deactivated and the import has been checked. wp wd-seo cleanup yoast and wp wd-seo cleanup yoast --dry-run only report counts. wp wd-seo cleanup yoast --yes writes a backup to wp-content/uploads/wd-seo-backups/, verifies it, then deletes Yoast post meta, term meta, and options. Yoast tables are listed and left in place. Restore with wp wd-seo cleanup yoast --restore=<backup>. The command refuses to run while Yoast is active.

### Rollback

```
wp plugin activate wordpress-seo
wp plugin deactivate wd-seo
```

Use wp plugin delete wd-seo instead of deactivating if WD SEO should be removed. Yoast data was never touched, so Yoast serves its previous tags again as soon as it is active. Deleting WD SEO removes WD SEO's own imported copies.

## Working on this repo

- Read ROADMAP.md before starting. Keep it updated with Ideas, Planned, and Done.
- Requires WordPress 6.6+ and PHP 8.0+. Use core APIs only and keep the plugin small.
- Escape output, sanitize input, check capabilities, and use nonces. Keep strings translatable with the wd-seo text domain.
- Run PHPCS with the WordPress standard before committing; it must report 0 errors and 0 warnings.
- Credit wilderness.dev in author and copyright fields. Do not add personal names.
- Bump the version in wd-seo.php (header and WD_SEO_VERSION), readme.txt (Stable tag and changelog), and CHANGELOG.md together. Write commit messages that list every change.
- Do not document WP-CLI commands or flags that the code does not implement.
