# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.0] - 2026-12-04

### Added

- `Workbook` with several named sheets, saved to a file (`save()`) or returned as a string (`toString()`).
- `Sheet` with a fluent, row-by-row API: `setHeader()`, `addRow()`, `addRows()` (accepts generators).
- Automatic cell types: text, integer, float, boolean, `DateTimeInterface` (real Excel dates shown as
  `dd/mm/yyyy`, or `dd/mm/yyyy hh:mm` when there is a time), empty cells, `Stringable` and enums.
- Bold header row, manual or automatic column widths, frozen first row, auto-filter on the header.
- Safe UTF-8 and XML handling: escaping, removal of characters forbidden in XML, repair of invalid UTF-8.
- Formula injection protection: text starting with `=`, `+`, `-`, `@`, tab or carriage return is stored
  as literal text with Excel's quote prefix.
- Validation of Excel limits: sheet names, 1,048,576 rows, 16,384 columns, 32,767 characters per cell.
- Optional `Laravel\XlsxResponse` download helper (Laravel is not a dependency).

[Unreleased]: https://github.com/houzanmee-spec/xlsx-lite/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/houzanmee-spec/xlsx-lite/releases/tag/v0.1.0
