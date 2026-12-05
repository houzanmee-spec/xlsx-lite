<?php

declare(strict_types=1);

namespace Houzanmee\XlsxLite;

use Houzanmee\XlsxLite\Internal\PackageWriter;

/**
 * An Excel workbook: a list of named sheets that can be saved to a file or returned as a string.
 *
 *     $workbook = new Workbook();
 *     $workbook->addSheet('Users')
 *         ->setHeader(['Name', 'Age'])
 *         ->addRow(['Alice', 31]);
 *     $workbook->save('users.xlsx');
 */
final class Workbook
{
    /** @var list<Sheet> */
    private array $sheets = [];
    private ?string $creator = null;

    /**
     * Adds a sheet and returns it. Without a name, "Sheet1", "Sheet2"... is used.
     *
     * Names follow Excel's rules: 1 to 31 characters, none of [ ] : * ? / \, unique (case-insensitive).
     */
    public function addSheet(?string $name = null): Sheet
    {
        if ($name === null) {
            $number = count($this->sheets) + 1;
            while ($this->hasSheet('Sheet' . $number)) {
                $number++;
            }
            $name = 'Sheet' . $number;
        }

        if ($this->hasSheet($name)) {
            throw new XlsxException(sprintf('A sheet named "%s" already exists.', $name));
        }

        $sheet = new Sheet($name);
        $this->sheets[] = $sheet;

        return $sheet;
    }

    public function getSheet(string $name): Sheet
    {
        foreach ($this->sheets as $sheet) {
            if (self::sameName($sheet->getName(), $name)) {
                return $sheet;
            }
        }

        throw new XlsxException(sprintf('There is no sheet named "%s".', $name));
    }

    public function hasSheet(string $name): bool
    {
        foreach ($this->sheets as $sheet) {
            if (self::sameName($sheet->getName(), $name)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<Sheet>
     */
    public function getSheets(): array
    {
        return $this->sheets;
    }

    /**
     * Author stored in the document properties (File > Info in Excel).
     */
    public function setCreator(?string $creator): self
    {
        $this->creator = $creator;

        return $this;
    }

    /**
     * Writes the workbook to a file, replacing it if it exists.
     */
    public function save(string $path): void
    {
        PackageWriter::write($this->sheets, $this->creator, $path);
    }

    /**
     * Returns the binary content of the .xlsx file, e.g. to send it as an HTTP download.
     */
    public function toString(): string
    {
        $file = tempnam(sys_get_temp_dir(), 'xlsx-lite-');
        if ($file === false) {
            throw new XlsxException('Cannot create a temporary file.');
        }

        try {
            $this->save($file);
            $content = file_get_contents($file);
            if ($content === false) {
                throw new XlsxException(sprintf('Cannot read back the temporary file "%s".', $file));
            }

            return $content;
        } finally {
            @unlink($file);
        }
    }

    private static function sameName(string $first, string $second): bool
    {
        // Excel compares sheet names case-insensitively, including accented letters.
        if (function_exists('mb_strtolower')) {
            return mb_strtolower($first, 'UTF-8') === mb_strtolower($second, 'UTF-8');
        }

        return strtolower($first) === strtolower($second);
    }
}
