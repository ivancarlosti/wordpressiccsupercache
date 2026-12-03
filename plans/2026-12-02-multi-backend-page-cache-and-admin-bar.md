# Multi-backend page cache and admin bar restructure

## Context

The plugin ships three page cache backends (local PHP page cache, Varnish Cache and
nginx FastCGI) but the registry in `includes/class-page-cache.php` stores a single slug in
`icc_gg_wordpress_super_cache_page_cache` and rejects a second backend unless the
`icc_gg_wordpress_super_cache_page_cache_exclusive` filter is returned as `false` from
`wp-config.php`. Site owners who run Varnish in front of nginx cannot enable both layers
from the UI.

The admin bar dropdown also mixes concerns in a single list: the black block holds the
flush action(s) plus a bare **Settings** link, the gray block holds the settings
shortcuts, and a second gray block holds the Redis Object Cache counters only. The
top-level entry is still labelled **Object Cache**, and the Brazilian Portuguese catalog
translates the menu label as "Supercache".

## Goal

- Enable several page cache backends at the same time, keeping the current
  single-backend behaviour as the default and behind an explicit opt-in checkbox.
- Restructure the admin bar into three visually distinct blocks: black flush actions,
  gray settings shortcuts and a third, differently coloured block with the stats of every
  enabled cache.
- Title the admin bar entry **Super Cache** and name every item after the tab it opens.
- Translate "Super Cache" correctly in `pt_BR`.

## Steps

1. **Registry** (`includes/class-page-cache.php`)
   - Store `active`, `enabled[]` and `exclusive` in the option; normalise `enabled` to
     known backend slugs and seed it from `active` for options written by older versions.
   - `enabled()` returns the stored selection, `is_active()` becomes a membership test
     (the `ICC_GG_SUPER_CACHE_PAGE_CACHE` constant still wins), `active()` keeps
     returning the primary backend for backwards compatibility.
   - `set_active()` adds/removes a slug instead of overwriting the selection;
     `set_exclusive()` stores the opt-in, `is_exclusive()` applies the existing filter on
     top of it and `is_exclusivity_forced()` detects a filter override so the UI can
     disable the checkbox.
   - `get_status()` reports `Enabled: A, B` when several caches run with the rule lifted
     and keeps the conflict wording when it is not.
   - `purge_active()` purges every enabled backend.
2. **Opt-in UI** (`includes/ui/tabs/local.php`, `includes/class-plugin.php`)
   - New `allow_multiple` checkbox in the Page Cache settings form, disabled with an
     explanatory description when the filter forces exclusivity.
   - `save_local_settings()` calls `set_exclusive( ! allow_multiple )` before enabling or
     disabling the local backend.
   - The status table lists every enabled backend instead of the single active one.
   - `varnish.php` and `nginx.php` get exclusivity-aware descriptions that point at the
     toggle.
3. **Conflict reporting** (`includes/ui/settings.php`, `includes/diagnostics.php`,
   `includes/class-cli-commands.php`)
   - The "more than one page cache" warning only appears in exclusive mode; a neutral
     notice replaces it when multiple caches are enabled on purpose.
   - Diagnostics and `wp icc-gg-wordpress-super-cache page-cache-status` list the enabled
     backends and the exclusivity state.
4. **Admin bar** (`includes/class-plugin.php`)
   - Top-level label `Super Cache`.
   - Black block: only the flush actions, in the order Redis Object Cache, Page Cache,
     Varnish Cache, nginx FastCGI, each shown when its backend is enabled.
   - Gray block: `Redis Object Cache Settings`, `Page Cache Settings`,
     `Varnish Cache Settings`, `nginx FastCGI Settings`, `Optimize Images Settings`
     (the bare **Settings** node is removed).
   - Third block with its own background colour: one row per enabled cache with the
     counters already available (`$wp_object_cache->info()`,
     `Local_Cache::cache_stats()`, `Varnish_Cache::get_status()`,
     `Nginx_Cache::get_cache_stats()`), plus the full figures in the tooltip.
   - `admin_bar_style()` paints the three blocks (`#000`, `#2c3338`, `#135e96`) and keeps
     the red error state.
5. **Docs, translations and validation**
   - README, `docs/page-cache.md`, `docs/nginx.md`, `docs/varnish.md`, `docs/testing.md`
     and `docs/screenshots/README.md` describe the opt-in rule and the new admin bar.
   - `pt_BR.po` translates `Super Cache` verbatim, new strings added, `.pot` refreshed,
     `pt_BR.mo` recompiled with `msgfmt`.
   - `php -l`, `tests/validate-plugin-layout.sh`, `tests/key-prefix.php`,
     `tests/validate-i18n.sh`.

## Risks

- The registry option gains keys; older versions reading it ignore `enabled`, so a
  downgrade falls back to `active`, which still mirrors the primary backend.
- `wp-config.php` constants keep forcing or blocking a backend; several constants can
  still produce the conflict wording, which is intentional and documented.
- Admin-bar stats scan the cache directories. Both scans are capped and cached in a
  one-minute transient, but a very large zone can still slow the first admin request
  after the transient expires.
- Running the local page cache together with Varnish/nginx means the front layer answers
  first and the PHP cache only runs on a miss; documented so nobody expects double hits.
- Renaming the existing flush verbs would drop translations in the seven other locales,
  so the current wording (`Clear Page Cache`, `Purge Varnish Cache`,
  `Purge nginx FastCGI Cache`) is preserved and only the Redis entry is renamed.
