<?php

declare(strict_types=1);

namespace Houzanmee\XlsxLite\Tests;

use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use Houzanmee\XlsxLite\Internal\Style;
use Houzanmee\XlsxLite\Tests\Fixtures\Color;
use Houzanmee\XlsxLite\Tests\Fixtures\Status;
use Houzanmee\XlsxLite\Tests\Support\XlsxFile;
use Houzanmee\XlsxLite\Workbook;
use Houzanmee\XlsxLite\XlsxException;
use PHPUnit\Framework\TestCase;
use stdClass;

final class CellTypesTest extends TestCase
{
    /**
     * @param array<mixed> $row
     */
    private static function file(array $row): XlsxFile
    {
        $workbook = new Workbook();
        $workbook->addSheet('Data')->addRow($row);

        return XlsxFile::fromWorkbook($workbook);
    }

    public function testStringsAreInlineStrings(): void
    {
        $cell = self::file(['hello'])->cell('A1');

        self::assertNotNull($cell);
        self::assertSame('inlineStr', $cell->getAttribute('t'));
        self::assertSame('hello', $cell->textContent);
        self::assertFalse($cell->hasAttribute('s'));
    }

    public function testNumericStringsStayText(): void
    {
        // Leading zeros (zip codes, phone numbers) must survive: strings are never converted to numbers.
        $cell = self::file(['00123'])->cell('A1');

        self::assertNotNull($cell);
        self::assertSame('inlineStr', $cell->getAttribute('t'));
        self::assertSame('00123', $cell->textContent);
    }

    public function testIntegersAreNumbers(): void
    {
        $file = self::file([42, -7, 0, PHP_INT_MAX]);

        foreach (['A1' => '42', 'B1' => '-7', 'C1' => '0', 'D1' => (string) PHP_INT_MAX] as $reference => $value) {
            $cell = $file->cell($reference);
            self::assertNotNull($cell);
            self::assertFalse($cell->hasAttribute('t'), 'A number cell has no type attribute.');
            self::assertSame($value, $cell->textContent);
        }
    }

    public function testFloatsAreNumbersWrittenWithADot(): void
    {
        $previous = setlocale(LC_NUMERIC, '0');
        setlocale(LC_NUMERIC, 'fr_FR.UTF-8', 'fr_FR', 'de_DE.UTF-8');
        try {
            $file = self::file([3.14, -0.5, 1.0e25, 0.1 + 0.2]);
        } finally {
            setlocale(LC_NUMERIC, (string) $previous);
        }

        self::assertSame('3.14', $file->cellText('A1'));
        self::assertSame('-0.5', $file->cellText('B1'));
        self::assertSame(1.0e25, (float) $file->cellText('C1'));
        self::assertSame(0.1 + 0.2, (float) $file->cellText('D1'));
        self::assertFalse($file->cell('A1')?->hasAttribute('t'));
    }

    public function testNonFiniteFloatsAreRejected(): void
    {
        $this->expectException(XlsxException::class);
        $this->expectExceptionMessage('A1');
        self::file([NAN]);
    }

    public function testBooleans(): void
    {
        $file = self::file([true, false]);

        self::assertSame('b', $file->cell('A1')?->getAttribute('t'));
        self::assertSame('1', $file->cellText('A1'));
        self::assertSame('b', $file->cell('B1')?->getAttribute('t'));
        self::assertSame('0', $file->cellText('B1'));
    }

    public function testNullAndEmptyStringAreEmptyCells(): void
    {
        $file = self::file(['a', null, '', 'd']);

        self::assertNull($file->cell('B1'));
        self::assertNull($file->cell('C1'));
        self::assertSame('d', $file->cellText('D1'));
    }

    public function testDatesBecomeExcelSerialsWithDayMonthYearFormat(): void
    {
        $file = self::file([new DateTimeImmutable('2024-01-15')]);
        $cell = $file->cell('A1');

        self::assertNotNull($cell);
        self::assertFalse($cell->hasAttribute('t'));
        self::assertSame((string) Style::DATE, $cell->getAttribute('s'));
        self::assertSame('45306', $cell->textContent);
        self::assertStringContainsString('formatCode="dd\\/mm\\/yyyy"', $file->entry('xl/styles.xml'));
    }

    public function testDateTimesKeepTheTimeOfDay(): void
    {
        $file = self::file([new DateTime('2024-01-15 12:00:00')]);

        self::assertSame((string) Style::DATETIME, $file->cell('A1')?->getAttribute('s'));
        self::assertSame('45306.5', $file->cellText('A1'));
    }

    public function testDatesKeepTheirWallClockTimeWhateverTheTimeZone(): void
    {
        $tokyo = new DateTimeImmutable('2024-01-15 18:00:00', new DateTimeZone('Asia/Tokyo'));
        $file = self::file([$tokyo]);

        self::assertSame(45306.75, (float) $file->cellText('A1'));
    }

    public function testStringableAndEnumValuesAreText(): void
    {
        $stringable = new class () implements \Stringable {
            public function __toString(): string
            {
                return 'from object';
            }
        };
        $file = self::file([$stringable, Status::Active, Color::Red]);

        self::assertSame('from object', $file->cellText('A1'));
        self::assertSame('active', $file->cellText('B1'));
        self::assertSame('Red', $file->cellText('C1'));
    }

    public function testUnsupportedValuesAreRejectedWithTheCellReference(): void
    {
        $this->expectException(XlsxException::class);
        $this->expectExceptionMessage('B1');
        self::file(['ok', new stdClass()]);
    }

    public function testUtf8TextIsPreserved(): void
    {
        $text = 'Ça marche : éèêë àâ ïî ôö ùûü ç œ æ ß ñ — €, “guillemets”, 日本語, emoji 🎉';
        self::assertSame($text, self::file([$text])->cellText('A1'));
    }

    public function testXmlSpecialCharactersAreEscaped(): void
    {
        $text = '<script>alert("x")</script> & \'quotes\' ]]>';
        $file = self::file([$text]);

        self::assertSame($text, $file->cellText('A1'));
        self::assertStringNotContainsString('<script>', $file->entry('xl/worksheets/sheet1.xml'));
    }

    public function testControlCharactersForbiddenInXmlAreRemoved(): void
    {
        self::assertSame("ab\tc", self::file(["a\x00b\x07\tc\x1F"])->cellText('A1'));
    }

    public function testInvalidUtf8IsReplacedInsteadOfBreakingTheFile(): void
    {
        self::assertSame("caf\u{FFFD}", self::file(["caf\xE9"])->cellText('A1'));
    }

    public function testSurroundingSpacesAndNewlinesArePreserved(): void
    {
        $file = self::file(['  padded  ', "line 1\nline 2"]);

        self::assertSame('  padded  ', $file->cellText('A1'));
        self::assertSame("line 1\nline 2", $file->cellText('B1'));
        $sheetXml = $file->entry('xl/worksheets/sheet1.xml');
        self::assertStringContainsString('<t xml:space="preserve">  padded  </t>', $sheetXml);
    }

    public function testTextLongerThanTheExcelLimitIsRejected(): void
    {
        $this->expectException(XlsxException::class);
        self::file([str_repeat('a', 32768)]);
    }

    public function testArrayKeysAreIgnored(): void
    {
        $file = self::file(['name' => 'Alice', 'age' => 31]);

        self::assertSame('Alice', $file->cellText('A1'));
        self::assertSame('31', $file->cellText('B1'));
    }

    public function testColumnsBeyondZAreNamedCorrectly(): void
    {
        $file = self::file(array_fill(0, 28, 'x'));

        self::assertNotNull($file->cell('Z1'));
        self::assertNotNull($file->cell('AA1'));
        self::assertNotNull($file->cell('AB1'));
    }

    public function testARejectedRowLeavesTheSheetUnchanged(): void
    {
        $workbook = new Workbook();
        $sheet = $workbook->addSheet('Data')->addRow(['first']);
        try {
            $sheet->addRow(['ok', new stdClass()]);
            self::fail('An exception was expected.');
        } catch (XlsxException) {
        }
        $sheet->addRow(['second']);

        $file = XlsxFile::fromWorkbook($workbook);
        self::assertSame(2, $sheet->getRowCount());
        self::assertSame('second', $file->cellText('A2'));
        self::assertNull($file->cell('A3'));
    }
}
