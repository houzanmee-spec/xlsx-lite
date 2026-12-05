<?php

declare(strict_types=1);

namespace Houzanmee\XlsxLite\Internal;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Houzanmee\XlsxLite\XlsxException;

/**
 * Converts PHP dates to Excel serial numbers (1900 date system).
 *
 * Excel stores a date as the number of days since 1899-12-30; the fractional part is the time of day.
 * The wall-clock time of the given date is kept as is: a date at 14:00 in Europe/Paris stays 14:00.
 *
 * @internal
 */
final class DateConverter
{
    /** Days between 1899-12-30 (Excel's epoch) and 1970-01-01 (Unix epoch). */
    private const UNIX_EPOCH_SERIAL = 25569;

    /** Serial number of 1900-03-01, the first day after Excel's fictitious 1900-02-29. */
    private const FIRST_SERIAL_AFTER_LEAP_BUG = 61;

    private function __construct()
    {
    }

    public static function toSerial(DateTimeInterface $date): float
    {
        $year = (int) $date->format('Y');
        if ($year < 1900 || $year > 9999) {
            throw new XlsxException(sprintf(
                'Date %s is outside the range supported by Excel (1900-01-01 to 9999-12-31).',
                $date->format('Y-m-d'),
            ));
        }

        // Re-read the wall-clock time as UTC so time zones and DST never shift the stored value.
        $wallClock = new DateTimeImmutable($date->format('Y-m-d\TH:i:s.u'), new DateTimeZone('UTC'));
        $seconds = $wallClock->getTimestamp() + ((int) $wallClock->format('u')) / 1_000_000;
        $serial = $seconds / 86_400 + self::UNIX_EPOCH_SERIAL;

        // Excel wrongly treats 1900 as a leap year, so dates before 1900-03-01 are shifted by one day.
        if ($serial < self::FIRST_SERIAL_AFTER_LEAP_BUG) {
            $serial -= 1;
        }

        return $serial;
    }

    public static function hasTime(DateTimeInterface $date): bool
    {
        return $date->format('H:i:s.u') !== '00:00:00.000000';
    }
}
