# Orphan Images strings are not translated

## Context

Commit `3b66150` (feat(orphan-images)) added the **Orphan Images** tab and regenerated
`languages/icc-gg-wordpress-super-cache.pot`, but the bundled `.po` catalogs were only refreshed with
the new `msgid`s: every one of the 52 strings that the tab, `ICC_GG_WordPress_Super_Cache_Orphan_Images`
and the `handle_orphan_images_request()` notices introduce landed with an empty `msgstr` in `ar`,
`es_MX`, `fr_FR`, `hi_IN`, `pt_BR` and `zh_CN` (and in `en_US` as well, which ships the source text as
its own translation). A site running any of those locales therefore showed the whole tab in English,
including the destructive confirmations, so an administrator could delete files after reading an
untranslated warning.

The remaining 156 untranslated entries of each catalog belong to older features (CloudFront, local
cache, Varnish, CLI) and are out of scope here.

## Goal

- Translate the 52 Orphan Images strings in all six non-English catalogs, keeping `%1$s` / `%2$s` /
  `%s` placeholders, the `#:` reference comments and the `#, php-format` flags untouched.
- Fill `en_US` with the source text (`msgstr` = `msgid`, `msgstr[1]` = `msgid_plural`) so the catalog
  is complete instead of half empty.
- Respect each catalog's `Plural-Forms`: two forms for `fr_FR`, `es_MX`, `pt_BR`, `hi_IN`, a single
  form for `zh_CN` and six forms for `ar`.
- Recompile every `.mo` so the shipped catalogs are not stale, and keep `tests/validate-i18n.sh`
  green.

## Steps

1. Collect the 52 orphan `msgid`s from the `.pot` (`includes/ui/tabs/orphans.php`,
   `includes/class-orphan-images.php` and the orphan handlers in `includes/class-plugin.php`).
2. Write the translations per locale and apply them only to empty `msgstr` slots, so the already
   translated `%s ago` of `pt_BR` is preserved (51 keys changed there, 52 elsewhere).
3. Adapt the wording to the existing vocabulary of each catalog (`traductions`/`téléversements` in
   French, `biblioteca multimedia` in Spanish, `biblioteca de mídia` / `pasta de uploads` in
   Portuguese, `上传文件夹` / `媒体库` in Chinese, `अपलोड फ़ोल्डर` / `मीडिया लाइब्रेरी` in Hindi,
   `مجلد التحميلات` / `مكتبة الوسائط` in Arabic).
4. Use count-neutral Arabic phrasings (for example `%1$s من الصور اليتيمة`) so that all six plural
   forms can keep every placeholder and pass `msgfmt --check`.
5. Update `PO-Revision-Date` to the date of the change and recompile with
   `msgfmt --check -o "${po%.po}.mo" "$po"`.
6. Verify every catalog: `msgfmt --check`, `tests/validate-i18n.sh`, and a runtime load of each `.mo`
   through `gettext` to print the labels and the plural strings for 0, 1, 2, 3, 11 and 100.

## Risks

- The translations are not native-reviewed; they reuse the terminology already present in each
  catalog, but a native speaker should still read the tab once.
- `fr_FR` and `pt_BR` declare `plural=(n > 1)`, so `0` renders as a singular ("0 image orpheline").
  That matches the header of those catalogs and WordPress' own French/Portuguese packages; changing
  it is a catalog-wide decision, not part of this fix.
- Arabic keeps a count-neutral wording (`%1$s من الصور اليتيمة`) above the singular, which reads
  correctly for every count but has no dedicated dual (`صورتان يتيمتان`) or 3–10 form, because every
  slot must keep both `%1$s` and `%2$s` for `msgfmt --check` to accept it.
- Regenerating the `.pot` again will not remove these translations, but a tool that rewrites the
  `.po` files from scratch would bring the empty `msgstr`s back. There is no CI guard that requires
  this copy to stay translated.
- The other 155 entries per catalog are still English; the tab is the only screen guaranteed to be
  translated after this change.
