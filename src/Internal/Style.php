<?php

declare(strict_types=1);

namespace Houzanmee\XlsxLite\Internal;

/**
 * Indexes of the cell formats declared in xl/styles.xml, and the XML of that file.
 *
 * @internal
 */
final class Style
{
    public const DEFAULT = 0;
    public const BOLD = 1;
    public const DATE = 2;
    public const DATETIME = 3;
    /** Text marked with Excel's "quote prefix" so it is never re-interpreted as a formula. */
    public const TEXT_LITERAL = 4;
    public const BOLD_TEXT_LITERAL = 5;

    /**
     * Day/month/year. The escaped slashes are literal, so neither Excel nor LibreOffice
     * swaps in the reader's locale order (mm/dd/yyyy in the US) or separator (dd.mm.yyyy).
     */
    public const DATE_FORMAT = 'dd\\/mm\\/yyyy';
    public const DATETIME_FORMAT = 'dd\\/mm\\/yyyy\\ hh:mm';

    private function __construct()
    {
    }

    public static function stylesheetXml(): string
    {
        $base = 'fillId="0" borderId="0" xfId="0"';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="2">'
            . '<numFmt numFmtId="164" formatCode="' . self::DATE_FORMAT . '"/>'
            . '<numFmt numFmtId="165" formatCode="' . self::DATETIME_FORMAT . '"/>'
            . '</numFmts>'
            . '<fonts count="2">'
            . '<font><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            . '</fonts>'
            . '<fills count="2">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '</fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="6">'
            . '<xf numFmtId="0" fontId="0" ' . $base . '/>'
            . '<xf numFmtId="0" fontId="1" ' . $base . ' applyFont="1"/>'
            . '<xf numFmtId="164" fontId="0" ' . $base . ' applyNumberFormat="1"/>'
            . '<xf numFmtId="165" fontId="0" ' . $base . ' applyNumberFormat="1"/>'
            . '<xf numFmtId="0" fontId="0" ' . $base . ' quotePrefix="1"/>'
            . '<xf numFmtId="0" fontId="1" ' . $base . ' applyFont="1" quotePrefix="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }
}
