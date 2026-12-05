<?php

declare(strict_types=1);

namespace Houzanmee\XlsxLite\Internal;

use DateTimeImmutable;
use DateTimeZone;
use Houzanmee\XlsxLite\Sheet;
use Houzanmee\XlsxLite\XlsxException;
use ZipArchive;

/**
 * Assembles the .xlsx package: a zip archive of XML parts linked by "relationships".
 *
 * [Content_Types].xml        declares the type of every part
 * _rels/.rels                points to the workbook and the document properties
 * docProps/core.xml, app.xml document properties (creator, creation date, application)
 * xl/workbook.xml            the list of sheets
 * xl/_rels/workbook.xml.rels points to each sheet and to the styles
 * xl/styles.xml              fonts and number formats
 * xl/worksheets/sheetN.xml   the cells of each sheet
 *
 * @internal
 */
final class PackageWriter
{
    private const NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const NS_PKG_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';
    private const XML_HEADER = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";

    private function __construct()
    {
    }

    /**
     * @param list<Sheet> $sheets
     */
    public static function write(array $sheets, ?string $creator, string $path): void
    {
        if ($sheets === []) {
            throw new XlsxException('A workbook needs at least one sheet.');
        }
        if (is_dir($path)) {
            throw new XlsxException(sprintf('Cannot save to "%s": it is a directory.', $path));
        }
        $directory = dirname($path);
        if (!is_dir($directory) || !is_writable($directory)) {
            throw new XlsxException(sprintf(
                'Cannot save to "%s": directory "%s" does not exist or is not writable.',
                $path,
                $directory,
            ));
        }

        $zip = new ZipArchive();
        $status = $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($status !== true) {
            throw new XlsxException(sprintf(
                'Cannot create the zip archive "%s" (ZipArchive error %d).',
                $path,
                $status,
            ));
        }

        // ZipArchive only reads added files when close() runs, so temporary files must outlive the loop.
        $temporaryFiles = [];
        try {
            self::add($zip, '[Content_Types].xml', self::contentTypesXml(count($sheets)));
            self::add($zip, '_rels/.rels', self::rootRelationshipsXml());
            self::add($zip, 'docProps/app.xml', self::appXml());
            self::add($zip, 'docProps/core.xml', self::coreXml($creator));
            self::add($zip, 'xl/workbook.xml', self::workbookXml($sheets));
            self::add($zip, 'xl/_rels/workbook.xml.rels', self::workbookRelationshipsXml(count($sheets)));
            self::add($zip, 'xl/styles.xml', Style::stylesheetXml());

            foreach ($sheets as $position => $sheet) {
                $temporaryFiles[] = $file = self::writeSheetToTemporaryFile($sheet, $position === 0);
                if (!$zip->addFile($file, 'xl/worksheets/sheet' . ($position + 1) . '.xml')) {
                    throw new XlsxException(sprintf('Cannot add sheet "%s" to the archive.', $sheet->getName()));
                }
            }

            if (!$zip->close()) {
                throw new XlsxException(sprintf(
                    'Cannot write the zip archive "%s": %s',
                    $path,
                    $zip->getStatusString(),
                ));
            }
        } catch (\Throwable $exception) {
            // Discard the half-built archive; close() may already have failed, so ignore its result.
            @$zip->unchangeAll();
            @$zip->close();
            throw $exception;
        } finally {
            foreach ($temporaryFiles as $file) {
                @unlink($file);
            }
        }
    }

    private static function add(ZipArchive $zip, string $name, string $content): void
    {
        if (!$zip->addFromString($name, $content)) {
            throw new XlsxException(sprintf('Cannot add "%s" to the archive.', $name));
        }
    }

    private static function writeSheetToTemporaryFile(Sheet $sheet, bool $selected): string
    {
        $file = tempnam(sys_get_temp_dir(), 'xlsx-lite-');
        if ($file === false) {
            throw new XlsxException('Cannot create a temporary file.');
        }
        $handle = fopen($file, 'wb');
        if ($handle === false) {
            @unlink($file);
            throw new XlsxException(sprintf('Cannot open the temporary file "%s".', $file));
        }

        try {
            $sheet->writeXml($handle, $selected);
        } catch (\Throwable $exception) {
            fclose($handle);
            @unlink($file);
            throw $exception;
        }
        fclose($handle);

        return $file;
    }

    private static function contentTypesXml(int $sheetCount): string
    {
        $xml = self::XML_HEADER
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml"'
            . ' ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml"'
            . ' ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/docProps/core.xml"'
            . ' ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '<Override PartName="/docProps/app.xml"'
            . ' ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>';

        for ($number = 1; $number <= $sheetCount; $number++) {
            $xml .= '<Override PartName="/xl/worksheets/sheet' . $number . '.xml"'
                . ' ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return $xml . '</Types>';
    }

    private static function rootRelationshipsXml(): string
    {
        return self::XML_HEADER
            . '<Relationships xmlns="' . self::NS_PKG_REL . '">'
            . '<Relationship Id="rId1" Type="' . self::NS_REL . '/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="' . self::NS_PKG_REL . '/metadata/core-properties"'
            . ' Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="' . self::NS_REL . '/extended-properties" Target="docProps/app.xml"/>'
            . '</Relationships>';
    }

    private static function appXml(): string
    {
        return self::XML_HEADER
            . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties">'
            . '<Application>xlsx-lite</Application>'
            . '</Properties>';
    }

    private static function coreXml(?string $creator): string
    {
        $now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
        $xml = self::XML_HEADER
            . '<cp:coreProperties'
            . ' xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties"'
            . ' xmlns:dc="http://purl.org/dc/elements/1.1/"'
            . ' xmlns:dcterms="http://purl.org/dc/terms/"'
            . ' xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">';
        if ($creator !== null && $creator !== '') {
            $xml .= '<dc:creator>' . Xml::escape(Xml::sanitize($creator)) . '</dc:creator>';
        }

        return $xml
            . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:created>'
            . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:modified>'
            . '</cp:coreProperties>';
    }

    /**
     * @param list<Sheet> $sheets
     */
    private static function workbookXml(array $sheets): string
    {
        $sheetList = '';
        $definedNames = '';
        foreach ($sheets as $position => $sheet) {
            $number = $position + 1;
            $sheetList .= '<sheet name="' . Xml::escape($sheet->getName()) . '" sheetId="' . $number
                . '" r:id="rId' . $number . '"/>';

            // Excel expects this hidden name next to every auto-filter; it uses absolute references.
            $range = $sheet->autoFilterRange();
            if ($range !== null) {
                $quotedName = "'" . str_replace("'", "''", $sheet->getName()) . "'";
                $absolute = preg_replace('/([A-Z]+)(\d+)/', '\$$1\$$2', $range);
                $definedNames .= '<definedName name="_xlnm._FilterDatabase" localSheetId="' . $position
                    . '" hidden="1">' . Xml::escape($quotedName . '!' . $absolute) . '</definedName>';
            }
        }

        return self::XML_HEADER
            . '<workbook xmlns="' . self::NS_MAIN . '" xmlns:r="' . self::NS_REL . '">'
            . '<bookViews><workbookView activeTab="0"/></bookViews>'
            . '<sheets>' . $sheetList . '</sheets>'
            . ($definedNames !== '' ? '<definedNames>' . $definedNames . '</definedNames>' : '')
            . '</workbook>';
    }

    private static function workbookRelationshipsXml(int $sheetCount): string
    {
        $xml = self::XML_HEADER . '<Relationships xmlns="' . self::NS_PKG_REL . '">';
        for ($number = 1; $number <= $sheetCount; $number++) {
            $xml .= '<Relationship Id="rId' . $number . '" Type="' . self::NS_REL . '/worksheet"'
                . ' Target="worksheets/sheet' . $number . '.xml"/>';
        }
        $xml .= '<Relationship Id="rId' . ($sheetCount + 1) . '" Type="' . self::NS_REL . '/styles"'
            . ' Target="styles.xml"/>';

        return $xml . '</Relationships>';
    }
}
