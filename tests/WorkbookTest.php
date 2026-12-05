<?php

declare(strict_types=1);

namespace Houzanmee\XlsxLite\Tests;

use Houzanmee\XlsxLite\Tests\Support\XlsxFile;
use Houzanmee\XlsxLite\Workbook;
use Houzanmee\XlsxLite\XlsxException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ZipArchive;

final class WorkbookTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/xlsx-lite-tests-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    public function testSavedFileIsAValidZipWithAllExpectedParts(): void
    {
        $path = $this->directory . '/out.xlsx';
        $workbook = new Workbook();
        $workbook->addSheet('Users')->setHeader(['Name'])->addRow(['Alice']);
        $workbook->addSheet('Orders')->addRow([1, 2, 3]);
        $workbook->save($path);

        $zip = new ZipArchive();
        self::assertTrue($zip->open($path, ZipArchive::CHECKCONS));
        $zip->close();

        self::assertSame("PK\x03\x04", substr((string) file_get_contents($path), 0, 4));
        self::assertSame([
            '[Content_Types].xml',
            '_rels/.rels',
            'docProps/app.xml',
            'docProps/core.xml',
            'xl/workbook.xml',
            'xl/_rels/workbook.xml.rels',
            'xl/styles.xml',
            'xl/worksheets/sheet1.xml',
            'xl/worksheets/sheet2.xml',
        ], XlsxFile::fromPath($path)->entryNames());
    }

    public function testEveryXmlPartIsWellFormed(): void
    {
        $workbook = new Workbook();
        $workbook->setCreator('Tests & <Co>');
        $workbook->addSheet("Ventes d'été")
            ->setHeader(['Produit', 'Prix', 'Date'])
            ->addRow(['Crème brûlée <&>', 4.5, new \DateTimeImmutable('2024-07-14')])
            ->freezeHeader()
            ->autoFilter()
            ->autoSizeColumns();
        $workbook->addSheet('Empty');

        $file = XlsxFile::fromWorkbook($workbook);
        foreach ($file->entryNames() as $name) {
            $file->dom($name); // asserts well-formedness
        }
        self::assertCount(9, $file->entryNames());
    }

    public function testToStringMatchesSave(): void
    {
        $workbook = new Workbook();
        $workbook->addSheet('Data')->addRow(['a', 1]);
        $path = $this->directory . '/same.xlsx';
        $workbook->save($path);

        $fromFile = XlsxFile::fromPath($path);
        $fromString = XlsxFile::fromWorkbook($workbook);
        self::assertSame(
            $fromFile->entry('xl/worksheets/sheet1.xml'),
            $fromString->entry('xl/worksheets/sheet1.xml'),
        );
    }

    public function testWorkbookCanBeSavedSeveralTimesAndKeepsGrowing(): void
    {
        $workbook = new Workbook();
        $sheet = $workbook->addSheet('Log')->addRow(['first']);
        XlsxFile::fromWorkbook($workbook);
        $sheet->addRow(['second']);

        $file = XlsxFile::fromWorkbook($workbook);
        self::assertSame('first', $file->cellText('A1'));
        self::assertSame('second', $file->cellText('A2'));
    }

    public function testSheetsAreListedInOrderWithTheirNames(): void
    {
        $workbook = new Workbook();
        $workbook->addSheet('Zèbre & Co');
        $workbook->addSheet();
        $workbook->addSheet('Last');

        $names = [];
        $sheets = XlsxFile::fromWorkbook($workbook)->xpath('xl/workbook.xml')->query('//m:sheets/m:sheet');
        self::assertNotFalse($sheets);
        foreach ($sheets as $sheet) {
            self::assertInstanceOf(\DOMElement::class, $sheet);
            $names[] = $sheet->getAttribute('name');
        }

        self::assertSame(['Zèbre & Co', 'Sheet2', 'Last'], $names);
    }

    public function testDefaultNamesSkipNamesAlreadyTaken(): void
    {
        $workbook = new Workbook();
        $workbook->addSheet('Sheet2');
        self::assertSame('Sheet3', $workbook->addSheet()->getName());
    }

    public function testGetSheetIsCaseInsensitive(): void
    {
        $workbook = new Workbook();
        $sheet = $workbook->addSheet('Été');

        self::assertSame($sheet, $workbook->getSheet('ÉTÉ'));
        self::assertTrue($workbook->hasSheet('été'));
        self::assertFalse($workbook->hasSheet('Hiver'));
    }

    public function testGetSheetThrowsForUnknownName(): void
    {
        $this->expectException(XlsxException::class);
        (new Workbook())->getSheet('Nope');
    }

    public function testDuplicateSheetNamesAreRejectedCaseInsensitively(): void
    {
        $workbook = new Workbook();
        $workbook->addSheet('Data');

        $this->expectException(XlsxException::class);
        $workbook->addSheet('DATA');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidSheetNames(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('a', 32)];
        yield 'slash' => ['a/b'];
        yield 'backslash' => ['a\\b'];
        yield 'colon' => ['a:b'];
        yield 'star' => ['a*b'];
        yield 'question mark' => ['a?b'];
        yield 'brackets' => ['[a]'];
        yield 'leading apostrophe' => ["'a"];
        yield 'trailing apostrophe' => ["a'"];
        yield 'reserved' => ['History'];
        yield 'control character' => ["a\x01b"];
        yield 'invalid utf-8' => ["a\xC3"];
    }

    #[DataProvider('invalidSheetNames')]
    public function testInvalidSheetNamesAreRejected(string $name): void
    {
        $this->expectException(XlsxException::class);
        (new Workbook())->addSheet($name);
    }

    public function testThirtyOneMultibyteCharactersAreAccepted(): void
    {
        $name = str_repeat('é', 31);
        self::assertSame($name, (new Workbook())->addSheet($name)->getName());
    }

    public function testSavingAnEmptyWorkbookFails(): void
    {
        $this->expectException(XlsxException::class);
        $this->expectExceptionMessage('at least one sheet');
        (new Workbook())->toString();
    }

    public function testSavingIntoAMissingDirectoryFails(): void
    {
        $workbook = new Workbook();
        $workbook->addSheet('A');

        $this->expectException(XlsxException::class);
        $workbook->save($this->directory . '/missing/out.xlsx');
    }

    public function testSavingOverwritesAnExistingFile(): void
    {
        $path = $this->directory . '/existing.xlsx';
        file_put_contents($path, 'not a zip');
        $workbook = new Workbook();
        $workbook->addSheet('A')->addRow(['fresh']);
        $workbook->save($path);

        self::assertSame('fresh', XlsxFile::fromPath($path)->cellText('A1'));
    }

    public function testCreatorIsStoredEscaped(): void
    {
        $workbook = new Workbook();
        $workbook->setCreator('Eve <eve> & "co"');
        $workbook->addSheet('A');

        $core = XlsxFile::fromWorkbook($workbook)->dom('docProps/core.xml');
        $creator = $core->getElementsByTagNameNS('http://purl.org/dc/elements/1.1/', 'creator')->item(0);
        self::assertNotNull($creator);
        self::assertSame('Eve <eve> & "co"', $creator->textContent);
    }

    public function testFirstSheetIsTheSelectedTab(): void
    {
        $workbook = new Workbook();
        $workbook->addSheet('One');
        $workbook->addSheet('Two');
        $file = XlsxFile::fromWorkbook($workbook);

        self::assertStringContainsString('tabSelected="1"', $file->entry('xl/worksheets/sheet1.xml'));
        self::assertStringNotContainsString('tabSelected', $file->entry('xl/worksheets/sheet2.xml'));
    }
}
