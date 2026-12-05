<?php

declare(strict_types=1);

namespace Houzanmee\XlsxLite\Internal;

/**
 * The XML of one cell plus its estimated display width (in characters), used for auto-sizing.
 *
 * @internal
 */
final class RenderedCell
{
    public function __construct(
        public readonly string $xml,
        public readonly float $width,
    ) {
    }
}
