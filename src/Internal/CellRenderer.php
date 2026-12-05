<?php

declare(strict_types=1);

namespace Houzanmee\XlsxLite\Internal;

use BackedEnum;
use DateTimeInterface;
use Houzanmee\XlsxLite\XlsxException;
use Stringable;
use UnitEnum;

/**
 * Detects the type of a PHP value and renders the matching <c> (cell) element.
 *
 * @internal
 */
final class CellRenderer
{
    /** Excel refuses cells holding more characters than this. */
    public const MAX_TEXT_LENGTH = 32767;

    /** Characters that make spreadsheet software treat text as a formula or command. */
    private const FORMULA_TRIGGERS = ['=', '+', '-', '@'];

    private function __construct()
    {
    }

    /**
     * @param string $reference Cell reference such as "B3".
     * @return RenderedCell|null Null for an empty cell (null or empty string), which is simply not written.
     */
    public static function render(mixed $value, string $reference, bool $bold): ?RenderedCell
    {
        if ($value instanceof BackedEnum) {
            $value = $value->value;
        } elseif ($value instanceof UnitEnum) {
            $value = $value->name;
        }

        return match (true) {
            $value === null, $value === '' => null,
            is_bool($value) => self::boolean($value, $reference, $bold),
            is_int($value), is_float($value) => self::number($value, $reference, $bold),
            $value instanceof DateTimeInterface => self::date($value, $reference),
            is_string($value) => self::text($value, $reference, $bold),
            $value instanceof Stringable => self::text((string) $value, $reference, $bold),
            default => throw new XlsxException(sprintf(
                'Cell %s: unsupported value of type %s.',
                $reference,
                get_debug_type($value),
            )),
        };
    }

    /**
     * True when text would be interpreted as a formula (CSV/formula injection) if typed or re-imported.
     */
    public static function looksLikeFormula(string $text): bool
    {
        if ($text === '') {
            return false;
        }
        if ($text[0] === "\t" || $text[0] === "\r") {
            return true;
        }

        $trimmed = ltrim($text, " \t\r\n");

        return $trimmed !== '' && in_array($trimmed[0], self::FORMULA_TRIGGERS, true);
    }

    /**
     * Number written in the form expected by the XML Schema "double" type (locale-independent).
     */
    public static function formatNumber(int|float $number): string
    {
        if (is_float($number) && !is_finite($number)) {
            throw new XlsxException('NAN and INF cannot be stored in a spreadsheet cell.');
        }

        if (is_int($number)) {
            return (string) $number;
        }

        // (string) $float only keeps 14 significant digits (the "precision" ini setting): use the shortest
        // representation that reads back as exactly the same float. The comma guard covers %G being
        // locale-aware on some platforms.
        $representation = '';
        for ($precision = 15; $precision <= 17; $precision++) {
            $representation = str_replace(',', '.', sprintf('%.' . $precision . 'G', $number));
            if ((float) $representation === $number) {
                break;
            }
        }

        return $representation;
    }

    private static function boolean(bool $value, string $reference, bool $bold): RenderedCell
    {
        $xml = '<c r="' . $reference . '" t="b"' . self::styleAttribute($bold ? Style::BOLD : Style::DEFAULT)
            . '><v>' . ($value ? '1' : '0') . '</v></c>';

        return new RenderedCell($xml, self::widthFor($value ? 4 : 5, $bold));
    }

    private static function number(int|float $value, string $reference, bool $bold): RenderedCell
    {
        try {
            $number = self::formatNumber($value);
        } catch (XlsxException $exception) {
            throw new XlsxException('Cell ' . $reference . ': ' . $exception->getMessage(), 0, $exception);
        }

        $xml = '<c r="' . $reference . '"' . self::styleAttribute($bold ? Style::BOLD : Style::DEFAULT)
            . '><v>' . $number . '</v></c>';

        return new RenderedCell($xml, self::widthFor(strlen($number), $bold));
    }

    private static function date(DateTimeInterface $value, string $reference): RenderedCell
    {
        try {
            $serial = DateConverter::toSerial($value);
        } catch (XlsxException $exception) {
            throw new XlsxException('Cell ' . $reference . ': ' . $exception->getMessage(), 0, $exception);
        }

        $withTime = DateConverter::hasTime($value);
        $style = $withTime ? Style::DATETIME : Style::DATE;
        $xml = '<c r="' . $reference . '"' . self::styleAttribute($style)
            . '><v>' . self::formatNumber($serial) . '</v></c>';
        // Displayed as "31/12/2024" (10 characters) or "31/12/2024 23:59" (16 characters).
        return new RenderedCell($xml, self::widthFor($withTime ? 16 : 10, false));
    }

    private static function text(string $value, string $reference, bool $bold): ?RenderedCell
    {
        $text = Xml::sanitize($value);
        if ($text === '') {
            return null;
        }

        $length = Xml::length($text);
        if ($length > self::MAX_TEXT_LENGTH) {
            throw new XlsxException(sprintf(
                'Cell %s: text of %d characters exceeds the Excel limit of %d.',
                $reference,
                $length,
                self::MAX_TEXT_LENGTH,
            ));
        }

        $literal = self::looksLikeFormula($text);
        $style = match (true) {
            $bold && $literal => Style::BOLD_TEXT_LITERAL,
            $bold => Style::BOLD,
            $literal => Style::TEXT_LITERAL,
            default => Style::DEFAULT,
        };

        // Without xml:space="preserve", spreadsheet software may drop leading/trailing whitespace.
        $preserve = trim($text) !== $text || str_contains($text, "\n") ? ' xml:space="preserve"' : '';

        $xml = '<c r="' . $reference . '" t="inlineStr"' . self::styleAttribute($style) . '>'
            . '<is><t' . $preserve . '>' . Xml::escape($text) . '</t></is></c>';

        $longestLine = 0;
        foreach (preg_split('/\R/u', $text) ?: [$text] as $line) {
            $longestLine = max($longestLine, Xml::length($line));
        }

        return new RenderedCell($xml, self::widthFor($longestLine, $bold));
    }

    private static function styleAttribute(int $style): string
    {
        return $style === Style::DEFAULT ? '' : ' s="' . $style . '"';
    }

    private static function widthFor(int $characters, bool $bold): float
    {
        return round($characters * ($bold ? 1.1 : 1.0) + 2.0, 2);
    }
}
