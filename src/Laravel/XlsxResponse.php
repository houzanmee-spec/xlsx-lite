<?php

declare(strict_types=1);

namespace Houzanmee\XlsxLite\Laravel;

use Houzanmee\XlsxLite\Workbook;
use Houzanmee\XlsxLite\XlsxException;
use Illuminate\Http\Response;

/**
 * Optional Laravel helper: turns a workbook into a download response.
 *
 * Laravel is NOT a dependency of xlsx-lite; this class only works when illuminate/http is installed.
 *
 *     return XlsxResponse::download($workbook, 'users.xlsx');
 */
final class XlsxResponse
{
    public const CONTENT_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private function __construct()
    {
    }

    public static function download(Workbook $workbook, string $filename = 'export.xlsx'): Response
    {
        if (!class_exists(Response::class)) {
            throw new XlsxException(
                'XlsxResponse::download() requires Laravel (illuminate/http). '
                . 'Outside Laravel, use $workbook->toString() with XlsxResponse::headers().',
            );
        }

        $content = $workbook->toString();

        return new Response($content, 200, self::headers($filename, strlen($content)));
    }

    /**
     * HTTP headers for an .xlsx download; usable with any framework.
     *
     * @return array<string, string>
     */
    public static function headers(string $filename, ?int $contentLength = null): array
    {
        $headers = [
            'Content-Type' => self::CONTENT_TYPE,
            'Content-Disposition' => self::contentDisposition($filename),
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($contentLength !== null) {
            $headers['Content-Length'] = (string) $contentLength;
        }

        return $headers;
    }

    /**
     * Builds an "attachment" Content-Disposition with an ASCII fallback and an RFC 6266 UTF-8 filename.
     */
    public static function contentDisposition(string $filename): string
    {
        // Keep only the base name and drop control characters (they would allow header injection).
        $name = basename(str_replace('\\', '/', $filename));
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]/', '', $name));
        if ($name === '' || $name === '.' || $name === '..') {
            $name = 'export';
        }
        if (!str_ends_with(strtolower($name), '.xlsx')) {
            $name .= '.xlsx';
        }
        if (preg_match('//u', $name) !== 1) {
            $name = (string) preg_replace('/[\x80-\xFF]/', '_', $name);
        }

        $ascii = (string) preg_replace('/[^\x20-\x7E]|["\\\\%]/u', '_', $name);

        return 'attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name);
    }
}
