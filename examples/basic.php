<?php

/**
 * Generates examples/output/report.xlsx.
 *
 * Run from the project root: php examples/basic.php
 */

declare(strict_types=1);

use Houzanmee\XlsxLite\Workbook;

require __DIR__ . '/../vendor/autoload.php';

$workbook = new Workbook();
$workbook->setCreator('xlsx-lite example');

// Sheet 1: typed values, bold header, frozen first row, filters and automatic widths.
$workbook->addSheet('Employees')
    ->setHeader(['Name', 'Department', 'Hired on', 'Salary (€)', 'Remote', 'Comment'])
    ->addRows([
        ['Amélie Durand', 'Ingénierie', new DateTimeImmutable('2021-03-15'), 52000, true, 'Équipe « plateforme »'],
        ['Bruno Lefèvre', 'Ventes', new DateTimeImmutable('2019-11-02'), 47500.5, false, null],
        ['Chloé Martin', 'Support', new DateTimeImmutable('2023-06-30'), 39000, true, '=HYPERLINK("http://x")'],
        ['Dmitri Ivanov', 'R&D <labs>', new DateTimeImmutable('2024-01-08 09:30'), 61000, false, '-1 (stays text)'],
    ])
    ->freezeHeader()
    ->autoFilter()
    ->autoSizeColumns();

// Sheet 2: manual column widths and data coming from a generator (memory-friendly).
$months = (static function (): Generator {
    foreach (['Janvier', 'Février', 'Mars'] as $index => $month) {
        yield [$month, 1000 * ($index + 1), round(0.15 * ($index + 1), 2)];
    }
})();

$workbook->addSheet('Summary')
    ->setHeader(['Month', 'Revenue', 'Growth'])
    ->addRows($months)
    ->setColumnWidths(['A' => 14, 'B' => 12, 'C' => 10]);

$directory = __DIR__ . '/output';
if (!is_dir($directory)) {
    mkdir($directory, 0775, true);
}

$path = $directory . '/report.xlsx';
$workbook->save($path);

echo 'Written ' . $path . ' (' . filesize($path) . " bytes)\n";
