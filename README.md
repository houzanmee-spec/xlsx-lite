# xlsx-lite

[![tests](https://github.com/houzanmee-spec/xlsx-lite/actions/workflows/tests.yml/badge.svg)](https://github.com/houzanmee-spec/xlsx-lite/actions/workflows/tests.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

Write valid Excel **.xlsx** files from PHP with **zero Composer dependencies**: just PHP 8.2+ and the `zip` extension.

Made for projects that only need to *export tables* (reports, admin exports, CSV replacements)
and do not want to install a full spreadsheet library.

*[Version française plus bas ↓](#en-français)*

## Features

- Several named sheets per workbook.
- Simple, fluent, row-by-row API; rows can come from arrays or generators.
- Automatic cell types: text, integers, decimals, booleans, dates (`DateTimeInterface` → real Excel dates
  shown as `dd/mm/yyyy`, plus `hh:mm` when there is a time), empty cells, `Stringable` objects and enums.
- Bold header row, column widths (manual or automatic), frozen first row, auto-filter on the header.
- Correct UTF-8 (accents, emoji, CJK…), safe XML escaping.
- **Formula injection protection**: text starting with `=`, `+`, `-` or `@` always stays text.
- Save to a file, or get the content as a string for a download.
- Optional Laravel download response; Laravel is **not** required.
- Low memory use: rows are buffered in a temporary stream that PHP moves to disk when it grows.

## Installation

```bash
composer require houzanmee/xlsx-lite
```

Requirements: PHP 8.2 or newer with `ext-zip` (enabled by default on most installs).

## Example in 10 lines

```php
use Houzanmee\XlsxLite\Workbook;

$workbook = new Workbook();
$workbook->addSheet('Users')
    ->setHeader(['Name', 'Email', 'Signed up', 'Orders', 'Active'])
    ->addRow(['Amélie', 'amelie@example.com', new DateTimeImmutable('2024-03-15'), 12, true])
    ->addRow(['Bruno', 'bruno@example.com', new DateTimeImmutable('2023-11-02'), 3, false])
    ->freezeHeader()
    ->autoFilter()
    ->autoSizeColumns();
$workbook->save('users.xlsx');
```

A fuller example lives in [`examples/basic.php`](examples/basic.php) (`php examples/basic.php`).

## Usage

### Sheets

```php
$workbook = new Workbook();
$sales = $workbook->addSheet('Sales');   // named sheet
$other = $workbook->addSheet();          // "Sheet2"
$workbook->getSheet('sales');            // lookup is case-insensitive, like Excel
$workbook->setCreator('ACME exports');   // optional document author
```

Sheet names follow Excel's rules (1–31 characters, none of `[ ] : * ? / \`, unique). An invalid name
throws `Houzanmee\XlsxLite\XlsxException`.

### Rows and types

```php
$sheet->setHeader(['Product', 'Price', 'In stock', 'Updated']);   // must be the first row; bold
$sheet->addRow(['Crème brûlée', 4.5, true, new DateTime()]);
$sheet->addRows($pdo->query('SELECT name, price, stock, updated_at FROM products', PDO::FETCH_NUM));
```

| PHP value                          | Excel cell                                                   |
|------------------------------------|--------------------------------------------------------------|
| `string`                           | text (numeric strings such as `"00123"` stay text)          |
| `int`, `float`                     | number (`NAN`/`INF` are rejected)                            |
| `bool`                             | TRUE / FALSE                                                 |
| `DateTimeInterface`                | date `dd/mm/yyyy`, or `dd/mm/yyyy hh:mm` if it has a time    |
| `null`, `''`                       | empty cell                                                   |
| `Stringable`, `BackedEnum`, enum   | text (`__toString()`, the enum's value, or its name)         |

Array keys are ignored: values are written from column A in order, so associative rows work.
Any other value (arrays, plain objects, resources) throws an `XlsxException` naming the cell.

### Layout

```php
$sheet->freezeHeader();                       // first row stays visible
$sheet->autoFilter();                         // filter drop-downs on the first row
$sheet->autoSizeColumns();                    // width estimated from content
$sheet->setColumnWidth('B', 30);              // by letter…
$sheet->setColumnWidth(0, 12);                // …or by zero-based index
$sheet->setColumnWidths([12, 30, 10]);        // A, B, C
$sheet->setColumnWidths(['D' => 20]);
```

Manual widths win over automatic ones.

### Save or download

```php
$workbook->save('/path/to/report.xlsx');      // replaces an existing file
$binary = $workbook->toString();              // e.g. for an HTTP response or an e-mail attachment
```

Plain PHP download:

```php
use Houzanmee\XlsxLite\Laravel\XlsxResponse;

$content = $workbook->toString();
foreach (XlsxResponse::headers('report.xlsx', strlen($content)) as $name => $value) {
    header($name . ': ' . $value);
}
echo $content;
```

### Laravel (optional)

```php
use Houzanmee\XlsxLite\Laravel\XlsxResponse;
use Houzanmee\XlsxLite\Workbook;

public function export()
{
    $workbook = new Workbook();
    $workbook->addSheet('Users')
        ->setHeader(['Name', 'Email'])
        ->addRows(User::query()->select('name', 'email')->cursor()->map(fn ($u) => [$u->name, $u->email]));

    return XlsxResponse::download($workbook, 'users.xlsx');
}
```

`download()` returns an `Illuminate\Http\Response` with the right `Content-Type`
(`application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`), a `Content-Disposition: attachment`
that supports accented file names, and `Content-Length`. It only needs `illuminate/http`, which every Laravel
app already has; xlsx-lite itself never requires it.

## Security: formula injection

When exported data comes from users, a value like `=HYPERLINK("http://evil.example")` or `=cmd|' /C calc'!A0`
can become a live formula ("CSV injection"). xlsx-lite always stores text as text (it never writes formulas),
and text whose first non-blank character is `=`, `+`, `-` or `@` (or that starts with a tab or a carriage return)
also gets Excel's **quote prefix** (like typing `'` before it). The value is unchanged, and it stays text even
if someone edits the cell and presses Enter.

> If a user later re-saves the file **as CSV** from their spreadsheet application, the quote prefix is not
> part of the CSV. That is the application's export, outside this library's control.

## Comparison with PhpSpreadsheet

[PhpSpreadsheet](https://github.com/PHPOffice/PhpSpreadsheet) is the reference PHP spreadsheet library and
an excellent choice. xlsx-lite is not a replacement; it covers one job: writing simple tables.

|                                   | xlsx-lite                         | PhpSpreadsheet                                |
|-----------------------------------|-----------------------------------|-----------------------------------------------|
| Composer dependencies             | **none**                          | several (e.g. `markbaker/*`, `maennchen/zipstream-php`, `composer/pcre`) |
| Source size                       | ~1,300 lines                      | very large (hundreds of classes)              |
| Write .xlsx                       | ✅                                | ✅                                            |
| Read files                        | ❌                                | ✅ xlsx, xls, ods, csv, html…                 |
| Other output formats              | ❌                                | ✅ xls, ods, csv, pdf, html                   |
| Formulas, calculation engine      | ❌                                | ✅                                            |
| Styling                           | bold header, column widths, date formats | complete (fonts, colours, borders, conditional formatting…) |
| Merged cells, images, charts, comments | ❌                           | ✅                                            |
| Memory model                      | rows buffered in a temporary stream | whole workbook kept in memory (cell caching available) |

Measured on one laptop (PHP 8.5, 100,000 rows × 5 typed columns, auto-size, filter, frozen header):
**1.9 s, 6 MB peak memory, 2.5 MB file**. Your numbers will differ; no benchmark against PhpSpreadsheet is
claimed here.

**Choose xlsx-lite** for exports with zero dependencies and low memory use.
**Choose PhpSpreadsheet** as soon as you need to read files, use formulas or style cells.

## Known limitations

- Write-only: no reading or editing of existing files.
- No formulas, merged cells, images, charts, comments, hyperlinks, data validation or protection.
- Styling is limited to the bold header and date formats; no colours, borders or number formats.
- Text is written as *inline strings* (no shared-string table): simpler and streamable, but files with many
  repeated strings are somewhat larger than Excel's own.
- Auto-size is an estimate based on the number of characters; it does not measure fonts.
- Excel keeps 15 significant digits: very large integers (above 2^53, e.g. IDs) lose precision.
  Pass them as strings to keep every digit.
- Dates use the 1900 date system, between 1900-01-01 and 9999-12-31. The wall-clock time is stored without
  a time zone (Excel has none): 14:00 in Paris is written as 14:00.
- Strings are never converted to numbers or dates: cast them yourself if they should be numeric.
- `toString()` holds the whole file in memory (rows themselves do not); use `save()` for very large files.
- The header must be the first row (`setHeader()` before any `addRow()`).

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Run `composer test` and `composer cs` before opening a pull request.

## License

[MIT](LICENSE) © Eliot Houzanme

---

## En français

**xlsx-lite** écrit des fichiers Excel **.xlsx** valides **sans aucune dépendance Composer**, avec seulement
PHP 8.2+ et l'extension `zip`. Elle est faite pour les projets qui veulent simplement exporter des tableaux sans
installer PhpSpreadsheet.

### Installation

```bash
composer require houzanmee/xlsx-lite
```

### Exemple

```php
use Houzanmee\XlsxLite\Workbook;

$classeur = new Workbook();
$classeur->addSheet('Clients')
    ->setHeader(['Nom', 'Ville', 'Inscrit le', 'Commandes', 'Actif'])
    ->addRow(['Amélie Durand', 'Lyon', new DateTimeImmutable('2024-03-15'), 12, true])
    ->freezeHeader()      // première ligne figée
    ->autoFilter()        // filtre automatique sur l'en-tête
    ->autoSizeColumns();  // largeur automatique
$classeur->save('clients.xlsx');            // ou $classeur->toString() pour un téléchargement
```

### Ce que fait la bibliothèque

- Plusieurs feuilles nommées, écriture ligne par ligne avec une API fluide.
- Détection des types : texte, entier, décimal, booléen, date (affichée en `jj/mm/aaaa`), cellule vide.
- En-tête en gras, largeur de colonnes manuelle ou automatique, première ligne figée, filtre automatique.
- UTF-8 correct (accents, emoji) et échappement XML sûr.
- **Protection contre l'injection de formules** : un texte qui commence par `=`, `+`, `-` ou `@` reste du texte.
- Avec Laravel (facultatif) : `return XlsxResponse::download($classeur, 'clients.xlsx');`

### Comparaison avec PhpSpreadsheet

xlsx-lite est **plus légère** (aucune dépendance, ~1 300 lignes, peu de mémoire) mais fait **beaucoup moins de
choses** : elle ne lit pas les fichiers et ne gère ni les formules, ni les couleurs, ni les bordures, ni les
cellules fusionnées, ni les images, ni les graphiques. Dès que vous en avez besoin, utilisez PhpSpreadsheet.

### Limites connues

Écriture seule ; style limité à l'en-tête en gras et aux dates ; largeur automatique estimée d'après le nombre
de caractères ; les très grands entiers (au-delà de 15 chiffres) perdent en précision dans Excel, donc passez-les
en chaîne ; dates entre 1900 et 9999, heure locale enregistrée sans fuseau horaire. La liste complète se trouve
dans la section [Known limitations](#known-limitations).
