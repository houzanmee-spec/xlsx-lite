<?php

declare(strict_types=1);

namespace Houzanmee\XlsxLite\Internal;

/**
 * Text helpers that guarantee well-formed XML output.
 *
 * @internal
 */
final class Xml
{
    /**
     * Characters that are forbidden in XML 1.0 documents (mostly C0 control characters).
     */
    private const INVALID_CHARS = '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u';

    private function __construct()
    {
    }

    /**
     * Returns valid UTF-8 text without characters forbidden by XML 1.0.
     *
     * Invalid UTF-8 byte sequences are replaced by U+FFFD; forbidden control characters are removed.
     */
    public static function sanitize(string $text): string
    {
        if (preg_match('//u', $text) !== 1) {
            // htmlspecialchars() with ENT_SUBSTITUTE repairs invalid UTF-8 without requiring ext-mbstring.
            $flags = ENT_NOQUOTES | ENT_XML1 | ENT_SUBSTITUTE;
            $text = htmlspecialchars_decode(htmlspecialchars($text, $flags, 'UTF-8'), ENT_NOQUOTES | ENT_XML1);
        }

        return (string) preg_replace(self::INVALID_CHARS, '', $text);
    }

    /**
     * Escapes text for use in XML element content or attribute values.
     *
     * Carriage returns are written as a character reference: XML parsers turn a literal CR into LF.
     */
    public static function escape(string $text): string
    {
        return str_replace("\r", '&#13;', htmlspecialchars($text, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8'));
    }

    /**
     * Number of Unicode code points in a valid UTF-8 string.
     */
    public static function length(string $text): int
    {
        return (int) preg_match_all('/./su', $text);
    }
}
