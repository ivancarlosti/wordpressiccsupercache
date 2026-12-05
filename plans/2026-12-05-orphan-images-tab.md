# Orphan Images tab

## Context

The plugin ships an image optimizer (`includes/class-image-optimizer.php`) that compresses the
media library in batches, but nothing looks at the opposite problem: image files that sit in
`wp-content/uploads` after the attachment that owned them is gone. Those leftovers are served by
nobody, still count against the hosting quota and are invisible in the Media Library.

The settings page registers its tabs in
`ICC_GG_WordPress_Super_Cache_Plugin::show_admin_page()` and renders one template per tab from
`includes/ui/tabs/`. Form posts are dispatched in `do_admin_actions()`, which runs on
`load-{screen}`, and every handler uses `check_admin_referer()`, the plugin capability check and
`redirect_with_messages()`. Admin JavaScript is a single jQuery file (`assets/js/admin.js`).

## Goal

Add an **Orphan Images** tab that finds image files inside the uploads folder which are not
registered in the Media Library, lists them largest first, sorts them client side by name, size or
date (clicking a column header inverts the order), deletes them one by one, and deletes all of them
after a confirmation alert.

## Definition of "orphan"

A file is an orphan when **all** of the following are true:

1. It lives inside the uploads folder of the scanned site, either directly in the uploads root
   (`uploads/logo.jpg`, the layout used when `uploads_use_yearmonth_folders` is off) or in the
   WordPress month folder (`uploads/2026/12/photo.jpg`).
2. Its extension belongs to one of the image mime types returned by `wp_get_mime_types()`.
3. No `_wp_attached_file`, `_wp_attachment_metadata` (main file, every `sizes[*].file`,
   `original_image`) or `_wp_attachment_backup_sizes` entry resolves to it.
4. The file name is not mentioned in `wp_posts.post_content`, in a content `wp_postmeta` value,
   in a non-transient `wp_options` value or in `wp_termmeta`.

Files under `uploads/sites/<id>/` are never candidates when the scan runs against the main site of
a network, and plugin folders such as `uploads/wpforms/` are outside the accepted layout, so they
are never listed or deleted.

"Attachments that no post uses" is explicitly **not** an orphan: those entries are still valid
Media Library records.

## Steps

1. `includes/class-orphan-images.php` — new service (singleton, same shape as the image
   optimizer):
   - `scan( $blog_id )` walks the uploads folder with `RecursiveIteratorIterator` and
     `RecursiveDirectoryIterator` (the pattern already used by `class-local-cache.php`), skips
     registered files, then reference-checks the candidates and stores the result in a per-user,
     per-site transient for 30 minutes.
   - `get_cached_scan()`, `delete_one()`, `delete_all()`, `summarize()`, `sites()`,
     `resolve_blog_id()`.
   - Multi site: `switch_to_blog()` around every scan/delete, so the selected site's uploads
     folder, post meta and options are the ones read, while the scan cache stays in the network
     admin context with the site id inside the transient key.
   - Guards: `realpath()` must stay inside the uploads folder, the path must be present in the
     cached scan, the file must be unregistered and unreferenced at delete time, deletion uses
     `wp_delete_file()` and never removes directories. `MAX_SCAN_FILES`/`SCAN_TIME_LIMIT` stop a
     runaway walk and set `truncated`.
2. `includes/ui/tabs/orphans.php` — new template: explanation, scan form, summary, results table
   with sortable headers, per-row delete forms and the bulk delete form.
3. `includes/class-plugin.php` — instantiate the service, register the `orphans` tab after
   `images`, dispatch `icc_gg_wordpress_super_cache_orphans` posts to
   `handle_orphan_images_request()`.
4. `assets/js/admin.js` — `setup_orphan_images_table()` sorts the rendered rows through their
   `data-name`/`data-size`/`data-time` attributes, toggles the direction when the active column is
   clicked again and confirms destructive submits with `window.confirm()`.
5. `assets/css/admin.css` — sortable header affordance, active-column arrow, size column
   alignment.
6. `docs/orphan-images.md` + `README.md` — document the definition, the safety checks, the
   multi site workflow and the filters.

## Multi site behaviour

The settings screen is registered on `network_admin_menu` when multi site is active, so it exists
only in Network Admin, which has no uploads folder of its own. The tab therefore shows a site
selector (populated from `get_sites()`) inside the scan form, and every scan, per-row delete and
bulk delete carries that site id:

- The default is the site the Network Admin screen runs in (the main site).
- The warning notice explains that each site has its own uploads folder and that the scan only
  looks at the selected one, and instructs the administrator to repeat the scan for every site
  whose media should be cleaned.
- The redirect after each action keeps `&icc_orphans_site=<id>#orphans`, so the tab reopens on the
  same site.

## More than 100 orphans

Above `BULK_LIMIT` (100) the tab:

- shows a warning that the list was truncated and why,
- renders only the 100 largest images,
- disables **Delete All** and explains how to continue (delete in smaller batches, then rescan),
- `delete_all()` refuses the request server side as well, so disabling the button is not the only
  protection.

## Risks

- **Irreversible deletion.** Mitigated by the narrow definition, the scan-time and delete-time
  reference checks, the scan-cache membership check, the `realpath()` containment check and the
  confirmation dialog. There is no trash and no backup of the deleted files; the optimizer backups
  in `wp-content/icc-gg-image-backups` live outside the uploads folder and are never touched.
- **References that only exist in PHP code** (hardcoded URLs in a theme or plugin) cannot be
  detected; the tab says so and always shows the exact relative path before deleting.
- Full-table `LIKE` reference checks are the expensive part on very large databases. They run
  `LIMIT 1` per table, can be disabled with the
  `icc_gg_wordpress_super_cache_orphan_images_reference_check` filter, and the scan stops after
  `SCAN_TIME_LIMIT` seconds.
- Attachment bookkeeping meta (`_wp_attached_file`, `_wp_attachment_metadata`,
  `_wp_attachment_backup_sizes`, `_wp_attachment_image_alt`, `_icc_gg_image_optimizer`) is
  excluded from the reference check: those rows describe an attachment, and stale rows for a
  deleted attachment would otherwise protect every file of a reset database.
- The scan cache itself lives in a transient, which is stored in `wp_options` when no external
  object cache is active; the options reference check therefore ignores `_transient_*` and
  `_site_transient_*` rows.
- Multi site networks with more than 500 sites only get the first 500 in the selector
  (`get_sites()` limit).
- Broken databases (metadata row without `_wp_attached_file`) cannot be resolved to a directory;
  the reference check on `wp_postmeta` still protects those files in the normal case.
- No pagination: the tab renders at most 100 rows, so the page stays small even when the scan
  finds thousands of files.
