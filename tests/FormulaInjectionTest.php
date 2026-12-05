<?php

declare(strict_types=1);

namespace Houzanmee\XlsxLite\Tests;

use Houzanmee\XlsxLite\Internal\CellRenderer;
use Houzanmee\XlsxLite\Internal\Style;
use Houzanmee\XlsxLite\Tests\Support\XlsxFile;
use Houzanmee\XlsxLite\Workbook;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FormulaInjectionTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function dangerousTexts(): iterable
    {
        yield 'equals' => ['=SUM(A1:A9)'];
        yield 'command execution' => ['=cmd|\' /C calc\'!A0'];
        yield 'hyperlink' => ['=HYPERLINK("http://evil.example","click")'];
        yield 'plus' => ['+1+1'];
        yield 'minus' => ['-2+3'];
        yield 'at sign' => ['@SUM(1,1)'];
        yield 'leading space' => ['  =1+1'];
        yield 'tab' => ["\t=1"];
        yield 'carriage return' => ["\r=1"];
    }

    #[DataProvider('dangerousTexts')]
    public function testFormulaLikeTextStaysLiteralText(string $text): void
    {
        $workbook = new Workbook();
        $workbook->addSheet('Data')->addRow([$text]);
        $file = XlsxFile::fromWorkbook($workbook);
        $cell = $file->cell('A1');

        self::assertNotNull($cell);
        // 1. Stored as a string, never as a formula.
        self::assertSame('inlineStr', $cell->getAttribute('t'));
        self::assertSame(0, $cell->getElementsByTagName('f')->length, 'No <f> (formula) element may be written.');
        $formulas = $file->xpath('xl/worksheets/sheet1.xml')->query('//m:f');
        self::assertNotFalse($formulas);
        self::assertSame(0, $formulas->length);
        // 2. The text is unchanged.
        self::assertSame($text, $cell->textContent);
        // 3. Marked with Excel's quote prefix, so editing the cell keeps it as text.
        self::assertSame((string) Style::TEXT_LITERAL, $cell->getAttribute('s'));
    }

    public function testQuotePrefixStyleIsDeclared(): void
    {
        $workbook = new Workbook();
        $workbook->addSheet('Data')->addRow(['=1']);
        $styles = XlsxFile::fromWorkbook($workbook)->xpath('xl/styles.xml');

        $literal = $styles->query('//m:cellXfs/m:xf')?->item(Style::TEXT_LITERAL);
        self::assertInstanceOf(\DOMElement::class, $literal);
        self::assertSame('1', $literal->getAttribute('quotePrefix'));
    }

    public function testFormulaLikeHeaderIsBoldAndLiteral(): void
    {
        $workbook = new Workbook();
        $workbook->addSheet('Data')->setHeader(['=Total']);
        $cell = XlsxFile::fromWorkbook($workbook)->cell('A1');

        self::assertSame((string) Style::BOLD_TEXT_LITERAL, $cell?->getAttribute('s'));
        self::assertSame('inlineStr', $cell?->getAttribute('t'));
    }

    public function testNegativeNumbersAreStillNumbers(): void
    {
        $workbook = new Workbook();
        $workbook->addSheet('Data')->addRow([-5, -1.5]);
        $file = XlsxFile::fromWorkbook($workbook);

        self::assertFalse($file->cell('A1')?->hasAttribute('t'));
        self::assertSame('-5', $file->cellText('A1'));
        self::assertFalse($file->cell('A1')?->hasAttribute('s'));
    }

    public function testOrdinaryTextIsNotMarked(): void
    {
        self::assertFalse(CellRenderer::looksLikeFormula('hello = world'));
        self::assertFalse(CellRenderer::looksLikeFormula('a-b'));
        self::assertFalse(CellRenderer::looksLikeFormula('me@example.com'));
        self::assertFalse(CellRenderer::looksLikeFormula(''));
    }
}
