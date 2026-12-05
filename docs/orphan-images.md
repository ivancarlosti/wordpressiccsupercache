# Orphan images

The **Orphan Images** tab lists the image files that live inside the uploads folder of a site without
an attachment pointing at them, and deletes the ones you pick. They are the leftovers of deleted
attachments, failed uploads, imports and files copied in by hand: nothing links to them, the Media
Library does not show them and they still count against the hosting quota.

## What counts as an orphan

A file is listed only when **all** of these are true:

1. It sits in the uploads folder of the scanned site, either in the WordPress month folder
   (`uploads/2026/12/photo.jpg`) or directly in the uploads root (`uploads/logo.jpg`, the layout used
   when `uploads_use_yearmonth_folders` is off).
2. Its extension belongs to an `image/*` mime type of `wp_get_mime_types()`, so videos, PDFs and
   archives are never touched.
3. No `_wp_attached_file`, `_wp_attachment_metadata` (main file, every `sizes[*].file` and
   `original_image`) or `_wp_attachment_backup_sizes` entry resolves to it.
4. The file name is not mentioned in `wp_posts.post_content`, in a content `wp_postmeta` value, in a
   non-transient `wp_options` value or in `wp_termmeta`.

Files under `uploads/sites/<id>/` are not candidates when the main site of a network is scanned, and
plugin folders such as `uploads/wpforms/` are outside the accepted layout. Deeper folders
(`uploads/2026/12/sub/file.jpg`) are skipped on purpose: the tab only deletes what it can map to the
WordPress layout.

An attachment that no post uses is **not** an orphan: it is still a valid Media Library record. Delete
it from the Media Library instead.

## Workflow

1. Open **Settings → ICC.gg WordPress Super Cache → Orphan Images** (Network Admin → Settings on
   multisite) and run **Scan Uploads Folder**. The scan is cached for 30 minutes for your user, so the
   tab can show the list without walking the folder again.
2. Review the list: name, folder, size and modification date. Click a column header to sort by name,
   size or modified date; clicking the same header again reverses the order.
3. Delete one file with its **Delete** button, or every listed file with **Delete All Orphan Images**.
   Both ask for confirmation first, and a deletion cannot be undone: there is no trash for these files.
4. Scan again after a batch of deletions when you want a fresh view of the folder.

## Multi site

Every site of a network has its own uploads folder, while the settings screen lives in Network Admin,
which has no uploads folder of its own. The tab therefore scans **one site at a time**:

1. Pick the site in the **Site** selector of the scan form. The selector lists the sites of the network
   (the first 500, ordered by id) and defaults to the site the Network Admin screen runs in — the main
   site.
2. Scan, review and delete. The scanned site is kept in the URL (`&icc_orphans_site=<id>#orphans`), so
   the tab reopens on the same site after every action.
3. Repeat for every site whose media you want to clean. The files of the other sites are never read,
   listed or deleted.

## More than 100 orphans

Above `ICC_GG_WordPress_Super_Cache_Orphan_Images::BULK_LIMIT` (100) the tab switches to a safer mode:

- only the **100 largest** files are listed,
- **Delete All** is disabled, and the server refuses the bulk delete as well,
- a warning explains that the list was capped and how to continue.

Delete some of the listed files — the list refills with the next largest ones after every deletion — and
scan again when the list gets short. The limit exists so a single click cannot empty a whole uploads
folder.

## Safety checks

The scan is only the first half; every deletion re-validates the file on the server:

- the path must be part of the last scan of that user and that site,
- `realpath()` must stay inside the uploads folder of the site (a symlink cannot escape it),
- the file must still be unregistered in the Media Library,
- the file name must still be absent from the content tables,
- only files are deleted, never folders, and `wp_delete_file()` does the removal.

The optimizer backups in `wp-content/icc-gg-image-backups` are outside the uploads folder, so they are
never listed or deleted.

A file that a theme or a plugin loads with a hardcoded URL cannot be recognized as used. The tab says so
in the results, so double check a file when you are not sure where it comes from.

## Scan limits

| Limit | Value | Effect |
|---|---|---|
| `MAX_SCAN_FILES` | 50000 | Filesystem entries visited per scan; the scan stops and reports that it is incomplete |
| `SCAN_TIME_LIMIT` | 20 s | Time spent checking references; the remaining files are reported as incomplete |
| `TRANSIENT_TTL` | 30 min | How long the result of a scan is kept |
| `BULK_LIMIT` | 100 | Files listed at once and accepted by **Delete All** |

A truncated scan shows a warning. Run it again: files that were already checked are visited quickly,
so a folder bigger than the limit is covered over a few runs.

## Filters

| Filter | Default | Purpose |
|---|---|---|
| `icc_gg_wordpress_super_cache_orphan_images_extensions` | `image/*` extensions of `wp_get_mime_types()` | Restrict or extend the scanned extensions, e.g. leave `svg` alone |
| `icc_gg_wordpress_super_cache_orphan_images_reference_check` | `true` | Return `false` to skip the content `LIKE` queries on very large databases |

```php
add_filter( 'icc_gg_wordpress_super_cache_orphan_images_extensions', function ( $extensions ) {
	unset( $extensions['svg'] );

	return $extensions;
} );
```

## Troubleshooting

- **The uploads folder could not be read** — the web server user cannot list the folder. Fix the
  permissions of `wp-content/uploads` (755 for folders, 644 for files).
- **The file could not be deleted** — the file or its folder is not writable by the web server.
- **Nothing is listed although the folder has old files** — those files are still registered or
  referenced, or they live in a folder the tab does not map to the WordPress layout. Check the
  "Kept Because Referenced" counter of the last scan.
- **The list is capped** — see [More than 100 orphans](#more-than-100-orphans).
