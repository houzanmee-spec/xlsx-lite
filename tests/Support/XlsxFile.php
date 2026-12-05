<?php

declare(strict_types=1);

namespace Houzanmee\XlsxLite\Tests\Support;

use DOMDocument;
use DOMXPath;
use Houzanmee\XlsxLite\Workbook;
use PHPUnit\Framework\Assert;
use ZipArchive;

/**
 * Opens a generated .xlsx in memory so tests can inspect its parts.
 */
final class XlsxFile
{
    public const NS_MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    /** @var array<string, string> */
    private array $entries = [];

    private function __construct(string $binary)
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx-lite-test-');
        Assert::assertIsString($path);
        file_put_contents($path, $binary);

        try {
            $zip = new ZipArchive();
            Assert::assertTrue($zip->open($path, ZipArchive::CHECKCONS) === true, 'The file is not a valid zip.');
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = (string) $zip->getNameIndex($index);
                $content = $zip->getFromIndex($index);
                Assert::assertIsString($content);
                $this->entries[$name] = $content;
            }
            $zip->close();
        } finally {
            unlink($path);
        }
    }

    public static function fromWorkbook(Workbook $workbook): self
    {
        return new self($workbook->toString());
    }

    public static function fromPath(string $path): self
    {
        $binary = file_get_contents($path);
        Assert::assertIsString($binary);

        return new self($binary);
    }

    /**
     * @return list<string>
     */
    public function entryNames(): array
    {
        return array_keys($this->entries);
    }

    public function entry(string $name): string
    {
        Assert::assertArrayHasKey($name, $this->entries, sprintf('Missing part "%s".', $name));

        return $this->entries[$name];
    }

    /**
     * Parses a part and fails the test if it is not well-formed XML.
     */
    public function dom(string $name): DOMDocument
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $document = new DOMDocument();
        $loaded = $document->loadXML($this->entry($name), LIBXML_NONET);
        $errors = array_map(static fn ($error) => trim($error->message), libxml_get_errors());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        Assert::assertTrue($loaded && $errors === [], sprintf(
            'Part "%s" is not well-formed XML: %s',
            $name,
            implode('; ', $errors),
        ));

        return $document;
    }

    public function xpath(string $name): DOMXPath
    {
        $xpath = new DOMXPath($this->dom($name));
        $xpath->registerNamespace('m', self::NS_MAIN);

        return $xpath;
    }

    /**
     * Returns the <c> element of a cell (e.g. "B2") in sheet N, or null when the cell is not written.
     */
    public function cell(string $reference, int $sheet = 1): ?\DOMElement
    {
        $nodes = $this->xpath('xl/worksheets/sheet' . $sheet . '.xml')
            ->query('//m:sheetData/m:row/m:c[@r="' . $reference . '"]');
        Assert::assertNotFalse($nodes);
        $node = $nodes->item(0);

        return $node instanceof \DOMElement ? $node : null;
    }

    public function cellText(string $reference, int $sheet = 1): string
    {
        $cell = $this->cell($reference, $sheet);
        Assert::assertNotNull($cell, sprintf('Cell %s was not written.', $reference));

        return $cell->textContent;
    }
}
