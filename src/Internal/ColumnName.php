<?php

declare(strict_types=1);

namespace Houzanmee\XlsxLite\Internal;

use Houzanmee\XlsxLite\XlsxException;

/**
 * Converts between zero-based column indexes and Excel column letters (0 => A, 26 => AA).
 *
 * @internal
 */
final class ColumnName
{
    public const MAX_COLUMNS = 16384;

    private function __construct()
    {
    }

    public static function fromIndex(int $index): string
    {
        if ($index < 0 || $index >= self::MAX_COLUMNS) {
            throw new XlsxException(sprintf(
                'Column index %d is out of range (0 to %d).',
                $index,
                self::MAX_COLUMNS - 1,
            ));
        }

        $name = '';
        $number = $index + 1;
        while ($number > 0) {
            $remainder = ($number - 1) % 26;
            $name = chr(65 + $remainder) . $name;
            $number = intdiv($number - 1, 26);
        }

        return $name;
    }

    public static function toIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        if (preg_match('/^[A-Z]{1,3}$/', $letters) !== 1) {
            throw new XlsxException(sprintf('"%s" is not a valid column name.', $letters));
        }

        $number = 0;
        foreach (str_split($letters) as $letter) {
            $number = $number * 26 + (ord($letter) - 64);
        }

        $index = $number - 1;
        if ($index >= self::MAX_COLUMNS) {
            throw new XlsxException(sprintf('Column "%s" is beyond the last Excel column (XFD).', $letters));
        }

        return $index;
    }
}
