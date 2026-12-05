# Contributing to xlsx-lite

Thanks for your interest! Bug reports, fixes and small improvements are welcome.

## Ground rules

- **No runtime dependencies.** xlsx-lite must keep working with only PHP 8.2+ and `ext-zip`.
  Development tools (`require-dev`) are fine.
- **Stay small.** The goal is fast, simple exports. Features such as reading files, formulas,
  charts or rich styling belong in [PhpSpreadsheet](https://github.com/PHPOffice/PhpSpreadsheet).
  If unsure, open an issue to discuss before writing code.
- Code is in English, typed, starts with `declare(strict_types=1);` and follows PSR-12.

## Getting started

```bash
git clone https://github.com/houzanmee-spec/xlsx-lite.git
cd xlsx-lite
composer install
```

## Before opening a pull request

```bash
composer test     # PHPUnit
composer cs       # PSR-12 check (composer cs-fix fixes most issues)
php examples/basic.php
```

- Add a test for every bug fix or new behaviour (see `tests/Support/XlsxFile.php` to inspect a generated file).
- If you can, open the generated file in Excel or LibreOffice to check it opens without a repair prompt.
- Add a line under `## [Unreleased]` in `CHANGELOG.md`.
- Keep pull requests focused on one change.

## Reporting a bug

Please include the PHP version, a minimal script that reproduces the problem and,
if relevant, the application (Excel, LibreOffice, Google Sheets, Numbers) and its version.
