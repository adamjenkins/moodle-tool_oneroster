# Test fixtures

All roster data here is fictional. Nothing is copied from `eportal-fixtures`. This repo builds
its own packages, so tests do not depend on that repo
(`dev-docs/gakushu-e-portal/RELATIONS.md` §7.5).

- `../classes/roster_builder.php` (`\tool_oneroster\tests\roster_builder`, autoloaded in tests): builds OneRoster 1.2 CSV (Japan Profile) packages. The files are at
  the ZIP root, in UTF-8 without a BOM, with every value quoted and the binding column order.
  PHPUnit builds each variant at run time. Variants: valid, kana-hiragana, kana-halfwidth,
  missing-uuid, bad-checkdigit, bool-uppercase, duplicate-uuid, delta-manifest, manifest-12,
  missing-file, bom, not-utf8, demographics, userprofiles, uppercase-uuid, nextyear and perf.
- `<variant>/RO_YYYYMMDD_<school code>.zip`: prebuilt packages for Behat. Rebuild them with
  `php tests/fixtures/build.php`.

The UUIDs follow the v4 pattern but are fixed values, not CSPRNG output. The school code
`B113210000014` (小学校, 東京都, 公立) is invented but has a valid MEXT check digit.
`B113210000019` is the same code with a wrong check digit.
