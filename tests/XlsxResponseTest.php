<?php

declare(strict_types=1);

namespace Houzanmee\XlsxLite\Tests;

use Houzanmee\XlsxLite\Laravel\XlsxResponse;
use Houzanmee\XlsxLite\Workbook;
use Houzanmee\XlsxLite\XlsxException;
use Illuminate\Http\Response;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class XlsxResponseTest extends TestCase
{
    public function testHeaders(): void
    {
        $headers = XlsxResponse::headers('report.xlsx', 1234);

        self::assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $headers['Content-Type']);
        self::assertSame(
            'attachment; filename="report.xlsx"; filename*=UTF-8\'\'report.xlsx',
            $headers['Content-Disposition'],
        );
        self::assertSame('1234', $headers['Content-Length']);
    }

    public function testContentLengthIsOptional(): void
    {
        self::assertArrayNotHasKey('Content-Length', XlsxResponse::headers('a.xlsx'));
    }

    public function testNonAsciiFilenamesGetAnAsciiFallback(): void
    {
        self::assertSame(
            'attachment; filename="r_sum_.xlsx"; filename*=UTF-8\'\'r%C3%A9sum%C3%A9.xlsx',
            XlsxResponse::contentDisposition('résumé.xlsx'),
        );
    }

    public function testExtensionIsAdded(): void
    {
        self::assertStringContainsString('filename="users.xlsx"', XlsxResponse::contentDisposition('users'));
        self::assertStringContainsString('filename="Users.XLSX"', XlsxResponse::contentDisposition('Users.XLSX'));
    }

    public function testDangerousFilenamesAreNeutralised(): void
    {
        $header = XlsxResponse::contentDisposition("../../etc/pa\"ss\r\nSet-Cookie: x=1");

        self::assertStringNotContainsString("\r", $header);
        self::assertStringNotContainsString("\n", $header);
        self::assertStringNotContainsString('..', $header);
        self::assertSame(1, substr_count($header, 'filename="'));
        self::assertStringContainsString('filename="pa_ssSet-Cookie: x=1.xlsx"', $header);
        self::assertStringContainsString('filename="export.xlsx"', XlsxResponse::contentDisposition(''));
        self::assertStringContainsString('filename="export.xlsx"', XlsxResponse::contentDisposition('dir/..'));
    }

    #[RunInSeparateProcess]
    public function testDownloadWithoutLaravelExplainsWhatIsMissing(): void
    {
        $workbook = new Workbook();
        $workbook->addSheet('A');

        $this->expectException(XlsxException::class);
        $this->expectExceptionMessage('illuminate/http');
        XlsxResponse::download($workbook);
    }

    #[RunInSeparateProcess]
    public function testDownloadBuildsALaravelResponse(): void
    {
        require __DIR__ . '/Fixtures/IlluminateResponseStub.php';
        $workbook = new Workbook();
        $workbook->addSheet('A')->addRow(['x']);

        $response = XlsxResponse::download($workbook, 'users.xlsx');

        self::assertInstanceOf(Response::class, $response);
        self::assertSame(200, $response->status);
        self::assertSame("PK\x03\x04", substr($response->content, 0, 4));
        self::assertSame((string) strlen($response->content), $response->headers['Content-Length']);
        self::assertSame(XlsxResponse::CONTENT_TYPE, $response->headers['Content-Type']);
        self::assertStringStartsWith('attachment; filename="users.xlsx"', $response->headers['Content-Disposition']);
    }
}
