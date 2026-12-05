<?php

declare(strict_types=1);

namespace Houzanmee\XlsxLite;

use Houzanmee\XlsxLite\Internal\CellRenderer;
use Houzanmee\XlsxLite\Internal\ColumnName;
use Houzanmee\XlsxLite\Internal\Xml;

/**
 * One worksheet. Rows are written one after another and buffered in a temporary stream
 * (kept in memory while small, moved to disk by PHP when it grows), so large exports stay cheap.
 *
 * Create sheets with {@see Workbook::addSheet()}.
 */
final class Sheet
{
    public const MAX_ROWS = 1_048_576;
    public const MAX_NAME_LENGTH = 31;

    private const DEFAULT_WIDTH = 8.43;
    private const MAX_AUTO_WIDTH = 80.0;
    private const MAX_WIDTH = 255.0;

    /** @var resource */
    private $rows;
    private int $rowCount = 0;
    private int $columnCount = 0;
    private bool $hasHeader = false;
    private bool $freezeHeader = false;
    private bool $autoFilter = false;
    private bool $autoSize = false;
    /** @var array<int, float> Widths set by the user, by zero-based column index. */
    private array $widths = [];
    /** @var array<int, float> Widest content seen so far, by zero-based column index. */
    private array $contentWidths = [];

    /**
     * @internal Use {@see Workbook::addSheet()}.
     */
    public function __construct(private readonly string $name)
    {
        self::assertValidName($name);

        $stream = fopen('php://temp/maxmemory:' . (2 * 1024 * 1024), 'w+b');
        if ($stream === false) {
            throw new XlsxException('Unable to open a temporary stream for the sheet rows.');
        }
        $this->rows = $stream;
    }

    public function __destruct()
    {
        fclose($this->rows);
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getRowCount(): int
    {
        return $this->rowCount;
    }

    /**
     * Writes the header row (always the first row, in bold).
     *
     * @param array<mixed> $titles
     */
    public function setHeader(array $titles): self
    {
        if ($this->rowCount > 0) {
            throw new XlsxException(sprintf(
                'Sheet "%s": the header must be set before any other row.',
                $this->name,
            ));
        }

        $this->writeRow($titles, true);
        $this->hasHeader = true;

        return $this;
    }

    /**
     * Appends one row. Array keys are ignored: values are written from column A, in order.
     *
     * Supported values: string, int, float, bool, null (empty cell), DateTimeInterface,
     * Stringable objects and enums.
     *
     * @param array<mixed> $values
     */
    public function addRow(array $values): self
    {
        $this->writeRow($values, false);

        return $this;
    }

    /**
     * @param iterable<array<mixed>> $rows
     */
    public function addRows(iterable $rows): self
    {
        foreach ($rows as $row) {
            $this->addRow($row);
        }

        return $this;
    }

    /**
     * Sets the width of one column, in characters (as in Excel's "Column width" dialog).
     *
     * @param int|string $column Zero-based index (0 = first value of each row) or letters such as "A" or "AB".
     */
    public function setColumnWidth(int|string $column, float $width): self
    {
        $index = is_int($column) ? $column : ColumnName::toIndex($column);
        ColumnName::fromIndex($index); // validates the range

        if ($width <= 0 || $width > self::MAX_WIDTH) {
            throw new XlsxException(sprintf(
                'Column width must be greater than 0 and at most %d, %s given.',
                (int) self::MAX_WIDTH,
                $width,
            ));
        }

        $this->widths[$index] = $width;

        return $this;
    }

    /**
     * Sets several widths at once: either a list ([20, 12, 30] for A, B, C) or keyed by letters (['A' => 20]).
     *
     * @param array<int|string, float|int> $widths
     */
    public function setColumnWidths(array $widths): self
    {
        foreach ($widths as $column => $width) {
            $this->setColumnWidth($column, (float) $width);
        }

        return $this;
    }

    /**
     * Sizes every column without an explicit width from its widest content (an estimate, see README).
     */
    public function autoSizeColumns(bool $enabled = true): self
    {
        $this->autoSize = $enabled;

        return $this;
    }

    /**
     * Keeps the first row visible while scrolling.
     */
    public function freezeHeader(bool $enabled = true): self
    {
        $this->freezeHeader = $enabled;

        return $this;
    }

    /**
     * Adds filter drop-downs on the first row, covering every written row and column.
     */
    public function autoFilter(bool $enabled = true): self
    {
        $this->autoFilter = $enabled;

        return $this;
    }

    public function hasHeader(): bool
    {
        return $this->hasHeader;
    }

    /**
     * Range covered by the auto-filter ("A1:C42"), or null when there is none.
     *
     * @internal
     */
    public function autoFilterRange(): ?string
    {
        if (!$this->autoFilter || $this->rowCount === 0 || $this->columnCount === 0) {
            return null;
        }

        return 'A1:' . ColumnName::fromIndex($this->columnCount - 1) . $this->rowCount;
    }

    /**
     * Writes the complete worksheet XML to the given stream.
     *
     * @internal
     * @param resource $output
     */
    public function writeXml($output, bool $selected): void
    {
        $dimension = $this->rowCount > 0 && $this->columnCount > 0
            ? 'A1:' . ColumnName::fromIndex($this->columnCount - 1) . $this->rowCount
            : 'A1';

        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<dimension ref="' . $dimension . '"/>'
            . $this->sheetViewsXml($selected)
            . '<sheetFormatPr defaultRowHeight="15"/>'
            . $this->columnsXml()
            . '<sheetData>';

        $tail = '</sheetData>';
        $range = $this->autoFilterRange();
        if ($range !== null) {
            $tail .= '<autoFilter ref="' . $range . '"/>';
        }
        $tail .= '</worksheet>';

        self::write($output, $head);
        rewind($this->rows);
        if (stream_copy_to_stream($this->rows, $output) === false) {
            throw new XlsxException(sprintf('Sheet "%s": unable to copy the buffered rows.', $this->name));
        }
        self::write($output, $tail);
    }

    /**
     * @param array<mixed> $values
     */
    private function writeRow(array $values, bool $bold): void
    {
        $rowNumber = $this->rowCount + 1;
        if ($rowNumber > self::MAX_ROWS) {
            throw new XlsxException(sprintf(
                'Sheet "%s": Excel supports at most %d rows.',
                $this->name,
                self::MAX_ROWS,
            ));
        }

        $values = array_values($values);
        if (count($values) > ColumnName::MAX_COLUMNS) {
            throw new XlsxException(sprintf(
                'Sheet "%s": Excel supports at most %d columns, row %d has %d.',
                $this->name,
                ColumnName::MAX_COLUMNS,
                $rowNumber,
                count($values),
            ));
        }

        $xml = '<row r="' . $rowNumber . '">';
        foreach ($values as $index => $value) {
            $cell = CellRenderer::render($value, ColumnName::fromIndex($index) . $rowNumber, $bold);
            if ($cell === null) {
                continue;
            }
            $xml .= $cell->xml;
            $this->contentWidths[$index] = max($this->contentWidths[$index] ?? 0.0, $cell->width);
        }
        $xml .= '</row>';

        // Only count the row once its XML is complete, so a rejected value leaves the sheet unchanged.
        self::write($this->rows, $xml);
        $this->rowCount = $rowNumber;
        $this->columnCount = max($this->columnCount, count($values));
    }

    private function sheetViewsXml(bool $selected): string
    {
        $view = '<sheetView workbookViewId="0"' . ($selected ? ' tabSelected="1"' : '') . '>';
        if ($this->freezeHeader) {
            $view .= '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>'
                . '<selection pane="bottomLeft" activeCell="A2" sqref="A2"/>';
        }

        return '<sheetViews>' . $view . '</sheetView></sheetViews>';
    }

    private function columnsXml(): string
    {
        $widths = $this->widths;
        if ($this->autoSize) {
            foreach ($this->contentWidths as $index => $width) {
                $widths[$index] ??= min(max($width, self::DEFAULT_WIDTH), self::MAX_AUTO_WIDTH);
            }
        }
        if ($widths === []) {
            return '';
        }

        ksort($widths);
        $xml = '<cols>';
        foreach ($widths as $index => $width) {
            $column = $index + 1;
            $xml .= '<col min="' . $column . '" max="' . $column . '" width="'
                . CellRenderer::formatNumber(round($width, 2)) . '" customWidth="1"/>';
        }

        return $xml . '</cols>';
    }

    private static function assertValidName(string $name): void
    {
        $problem = match (true) {
            $name === '' => 'it is empty',
            preg_match('//u', $name) !== 1 => 'it is not valid UTF-8',
            Xml::length($name) > self::MAX_NAME_LENGTH => 'it is longer than 31 characters',
            preg_match('/[\[\]:*?\/\\\\]/', $name) === 1 => 'it contains one of the characters [ ] : * ? / \\',
            Xml::sanitize($name) !== $name => 'it contains control characters',
            str_starts_with($name, "'") || str_ends_with($name, "'") => 'it starts or ends with an apostrophe',
            strtolower($name) === 'history' => '"History" is reserved by Excel',
            default => null,
        };

        if ($problem !== null) {
            throw new XlsxException(sprintf('Invalid sheet name "%s": %s.', $name, $problem));
        }
    }

    /**
     * @param resource $stream
     */
    private static function write($stream, string $data): void
    {
        if (fwrite($stream, $data) !== strlen($data)) {
            throw new XlsxException('Unable to write to a temporary stream (disk full?).');
        }
    }
}
