<?php

declare(strict_types=1);

namespace Houzanmee\XlsxLite\Tests;

use Houzanmee\XlsxLite\Internal\Style;
use Houzanmee\XlsxLite\Sheet;
use Houzanmee\XlsxLite\Tests\Support\XlsxFile;
use Houzanmee\XlsxLite\Workbook;
use Houzanmee\XlsxLite\XlsxException;
use PHPUnit\Framework\TestCase;

final class SheetLayoutTest extends TestCase
{
    /**
     * @return array<int, float> Column widths by 1-based column number.
     */
    private static function widths(XlsxFile $file): array
    {
        $widths = [];
        $columns = $file->xpath('xl/worksheets/sheet1.xml')->query('//m:cols/m:col');
        self::assertNotFalse($columns);
        foreach ($columns as $column) {
            self::assertInstanceOf(\DOMElement::class, $column);
            self::assertSame($column->getAttribute('min'), $column->getAttribute('max'));
            self::assertSame('1', $column->getAttribute('customWidth'));
            $widths[(int) $column->getAttribute('min')] = (float) $column->getAttribute('width');
        }

        return $widths;
    }

    public function testHeaderIsBoldAndFirst(): void
    {
        $workbook = new Workbook();
        $workbook->addSheet('Data')->setHeader(['Name', 2024, true])->addRow(['Alice', 1, false]);
        $file = XlsxFile::fromWorkbook($workbook);

        foreach (['A1', 'B1', 'C1'] as $reference) {
            self::assertSame((string) Style::BOLD, $file->cell($reference)?->getAttribute('s'));
        }
        self::assertFalse($file->cell('A2')?->hasAttribute('s'));
        $boldFont = $file->xpath('xl/styles.xml')->query('//m:fonts/m:font[2]/m:b');
        self::assertNotFalse($boldFont);
        self::assertSame(1, $boldFont->length, 'The second font is bold.');
    }

    public function testHeaderAfterRowsIsRejected(): void
    {
        $sheet = (new Workbook())->addSheet('Data')->addRow(['row']);

        $this->expectException(XlsxException::class);
        $sheet->setHeader(['too late']);
    }

    public function testFreezeHeaderFreezesTheFirstRow(): void
    {
        $workbook = new Workbook();
        $sheet = $workbook->addSheet('Data')->setHeader(['A'])->freezeHeader();
        $xpath = XlsxFile::fromWorkbook($workbook)->xpath('xl/worksheets/sheet1.xml');

        $node = $xpath->query('//m:sheetViews/m:sheetView/m:pane')?->item(0);
        self::assertInstanceOf(\DOMElement::class, $node);
        self::assertSame('1', $node->getAttribute('ySplit'));
        self::assertSame('A2', $node->getAttribute('topLeftCell'));
        self::assertSame('frozen', $node->getAttribute('state'));
        self::assertTrue($sheet->hasHeader());
    }

    public function testNoPaneWithoutFreeze(): void
    {
        $workbook = new Workbook();
        $workbook->addSheet('Data')->setHeader(['A']);

        $sheetXml = XlsxFile::fromWorkbook($workbook)->entry('xl/worksheets/sheet1.xml');
        self::assertStringNotContainsString('<pane', $sheetXml);
    }

    public function testAutoFilterCoversHeaderAndAllRows(): void
    {
        $workbook = new Workbook();
        $workbook->addSheet("L'été")
            ->setHeader(['Name', 'Age', 'City'])
            ->addRows([['Alice', 31, 'Paris'], ['Bob', 25], ['Chloé', 40, 'Lyon']])
            ->autoFilter();
        $file = XlsxFile::fromWorkbook($workbook);

        $filter = $file->xpath('xl/worksheets/sheet1.xml')->query('//m:autoFilter')?->item(0);
        self::assertInstanceOf(\DOMElement::class, $filter);
        self::assertSame('A1:C4', $filter->getAttribute('ref'));

        $name = $file->xpath('xl/workbook.xml')->query('//m:definedNames/m:definedName')?->item(0);
        self::assertInstanceOf(\DOMElement::class, $name);
        self::assertSame('_xlnm._FilterDatabase', $name->getAttribute('name'));
        self::assertSame('0', $name->getAttribute('localSheetId'));
        self::assertSame("'L''été'!\$A\$1:\$C\$4", $name->textContent);
    }

    public function testAutoFilterOnAnEmptySheetIsSkipped(): void
    {
        $workbook = new Workbook();
        $workbook->addSheet('Data')->autoFilter();
        $file = XlsxFile::fromWorkbook($workbook);

        self::assertStringNotContainsString('autoFilter', $file->entry('xl/worksheets/sheet1.xml'));
        self::assertStringNotContainsString('definedNames', $file->entry('xl/workbook.xml'));
    }

    public function testDimensionMatchesTheData(): void
    {
        $workbook = new Workbook();
        $workbook->addSheet('Data')->addRow([1])->addRow([1, 2, 3, 4]);
        $workbook->addSheet('Empty');
        $file = XlsxFile::fromWorkbook($workbook);

        self::assertStringContainsString('<dimension ref="A1:D2"/>', $file->entry('xl/worksheets/sheet1.xml'));
        self::assertStringContainsString('<dimension ref="A1"/>', $file->entry('xl/worksheets/sheet2.xml'));
    }

    public function testManualColumnWidthsByIndexOrLetter(): void
    {
        $workbook = new Workbook();
        $workbook->addSheet('Data')
            ->addRow(['a', 'b', 'c'])
            ->setColumnWidth(0, 20)
            ->setColumnWidth('C', 12.5)
            ->setColumnWidths(['AA' => 7]);

        self::assertSame([1 => 20.0, 3 => 12.5, 27 => 7.0], self::widths(XlsxFile::fromWorkbook($workbook)));
    }

    public function testColumnWidthsAsAList(): void
    {
        $workbook = new Workbook();
        $workbook->addSheet('Data')->setColumnWidths([10, 20, 30]);

        self::assertSame([1 => 10.0, 2 => 20.0, 3 => 30.0], self::widths(XlsxFile::fromWorkbook($workbook)));
    }

    public function testNoColsElementByDefault(): void
    {
        $workbook = new Workbook();
        $workbook->addSheet('Data')->addRow(['some text']);

        $sheetXml = XlsxFile::fromWorkbook($workbook)->entry('xl/worksheets/sheet1.xml');
        self::assertStringNotContainsString('<cols>', $sheetXml);
    }

    public function testInvalidWidthsAreRejected(): void
    {
        $sheet = (new Workbook())->addSheet('Data');

        foreach ([[0, 0.0], [0, 300.0], [-1, 10.0], ['1A', 10.0]] as [$column, $width]) {
            try {
                $sheet->setColumnWidth($column, $width);
                self::fail(sprintf('Width %s for column %s should be rejected.', $width, $column));
            } catch (XlsxException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testAutoSizeFollowsTheWidestContent(): void
    {
        $workbook = new Workbook();
        $workbook->addSheet('Data')
            ->setHeader(['Id', 'Description', 'Date'])
            ->addRow([1, str_repeat('x', 40), new \DateTimeImmutable('2024-01-01')])
            ->addRow([2, 'short', null])
            ->autoSizeColumns();
        $widths = self::widths(XlsxFile::fromWorkbook($workbook));

        self::assertEqualsWithDelta(8.43, $widths[1], 0.001, 'Narrow columns keep the default width.');
        self::assertEqualsWithDelta(42.0, $widths[2], 0.001);
        self::assertEqualsWithDelta(12.0, $widths[3], 0.001);
    }

    public function testAutoSizeCountsCharactersNotBytesAndUsesTheLongestLine(): void
    {
        $workbook = new Workbook();
        $workbook->addSheet('Data')
            ->addRow([str_repeat('é', 20), "short\n" . str_repeat('y', 15)])
            ->autoSizeColumns();
        $widths = self::widths(XlsxFile::fromWorkbook($workbook));

        self::assertEqualsWithDelta(22.0, $widths[1], 0.001);
        self::assertEqualsWithDelta(17.0, $widths[2], 0.001);
    }

    public function testAutoSizeIsCappedAndManualWidthsWin(): void
    {
        $workbook = new Workbook();
        $workbook->addSheet('Data')
            ->addRow([str_repeat('x', 500), str_repeat('x', 50)])
            ->setColumnWidth('B', 15)
            ->autoSizeColumns();
        $widths = self::widths(XlsxFile::fromWorkbook($workbook));

        self::assertEqualsWithDelta(80.0, $widths[1], 0.001);
        self::assertEqualsWithDelta(15.0, $widths[2], 0.001);
    }

    public function testRowsAreNumberedFromOne(): void
    {
        $workbook = new Workbook();
        $sheet = $workbook->addSheet('Data')->setHeader(['h'])->addRows((function () {
            yield ['r1'];
            yield [];
            yield ['r3'];
        })());

        self::assertSame(4, $sheet->getRowCount());
        $rows = XlsxFile::fromWorkbook($workbook)->xpath('xl/worksheets/sheet1.xml')->query('//m:sheetData/m:row/@r');
        self::assertNotFalse($rows);
        $numbers = [];
        foreach ($rows as $row) {
            $numbers[] = $row->nodeValue;
        }
        self::assertSame(['1', '2', '3', '4'], $numbers);
    }

    public function testTooManyColumnsAreRejected(): void
    {
        $this->expectException(XlsxException::class);
        (new Workbook())->addSheet('Data')->addRow(array_fill(0, 16385, 1));
    }

    public function testSheetConstantsMatchExcelLimits(): void
    {
        self::assertSame(1_048_576, Sheet::MAX_ROWS);
        self::assertSame(31, Sheet::MAX_NAME_LENGTH);
    }
}
