<?php

declare(strict_types=1);

namespace Houzanmee\XlsxLite\Tests;

use DateTimeImmutable;
use Houzanmee\XlsxLite\Internal\ColumnName;
use Houzanmee\XlsxLite\Internal\DateConverter;
use Houzanmee\XlsxLite\Internal\Xml;
use Houzanmee\XlsxLite\XlsxException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InternalHelpersTest extends TestCase
{
    /**
     * @return iterable<array{int, string}>
     */
    public static function columns(): iterable
    {
        yield [0, 'A'];
        yield [25, 'Z'];
        yield [26, 'AA'];
        yield [51, 'AZ'];
        yield [52, 'BA'];
        yield [701, 'ZZ'];
        yield [702, 'AAA'];
        yield [16383, 'XFD'];
    }

    #[DataProvider('columns')]
    public function testColumnNamesRoundTrip(int $index, string $letters): void
    {
        self::assertSame($letters, ColumnName::fromIndex($index));
        self::assertSame($index, ColumnName::toIndex($letters));
        self::assertSame($index, ColumnName::toIndex(strtolower($letters)));
    }

    public function testColumnOutOfRange(): void
    {
        $this->expectException(XlsxException::class);
        ColumnName::fromIndex(16384);
    }

    public function testColumnLettersBeyondXfdAreRejected(): void
    {
        $this->expectException(XlsxException::class);
        ColumnName::toIndex('XFE');
    }

    /**
     * Expected values checked against Excel (1900 date system).
     *
     * @return iterable<array{string, float}>
     */
    public static function dates(): iterable
    {
        yield ['1900-01-01', 1.0];
        yield ['1900-02-28', 59.0];
        yield ['1900-03-01', 61.0];
        yield ['1970-01-01', 25569.0];
        yield ['2000-01-01', 36526.0];
        yield ['2024-01-15', 45306.0];
        yield ['2024-01-15 06:00:00', 45306.25];
        yield ['9999-12-31', 2958465.0];
    }

    #[DataProvider('dates')]
    public function testDateSerials(string $date, float $serial): void
    {
        self::assertEqualsWithDelta($serial, DateConverter::toSerial(new DateTimeImmutable($date)), 1e-9);
    }

    public function testDatesBefore1900AreRejected(): void
    {
        $this->expectException(XlsxException::class);
        DateConverter::toSerial(new DateTimeImmutable('1899-12-31'));
    }

    public function testHasTime(): void
    {
        self::assertFalse(DateConverter::hasTime(new DateTimeImmutable('2024-01-01')));
        self::assertTrue(DateConverter::hasTime(new DateTimeImmutable('2024-01-01 00:00:01')));
    }

    public function testCarriageReturnsSurviveXmlParsing(): void
    {
        self::assertSame("a&#13;\nb", Xml::escape("a\r\nb"));
    }

    /**
     * @return iterable<array{float, string}>
     */
    public static function floats(): iterable
    {
        yield [1.0, '1'];
        yield [0.5, '0.5'];
        yield [-0.25, '-0.25'];
        yield [1.0E-10, '1.0E-10'];
        yield [123456789.123, '123456789.123'];
        yield [0.1 + 0.2, '0.30000000000000004'];
    }

    #[DataProvider('floats')]
    public function testFloatsUseTheShortestExactRepresentation(float $value, string $expected): void
    {
        $actual = \Houzanmee\XlsxLite\Internal\CellRenderer::formatNumber($value);

        self::assertSame($expected, $actual);
        self::assertSame($value, (float) $actual);
    }

    public function testXmlHelpers(): void
    {
        self::assertSame('&lt;a href=&quot;x&quot;&gt;&amp;&apos;', Xml::escape('<a href="x">&\''));
        self::assertSame('AB', Xml::sanitize("A\x0BB\u{FFFE}"));
        self::assertSame("a &amp; b\u{FFFD}", Xml::sanitize("a &amp; b\xFF"), 'Entities in the input are kept as is.');
        self::assertSame(3, Xml::length('été'));
    }
}
