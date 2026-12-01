<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * One encoding of a media item (a WebP and a JPEG of the same image, an MP4 and a WebM of the
 * same video).
 */
final class MediaSource
{
    public function __construct(
        public readonly string $url,
        public readonly ?string $mimeType = null,
        public readonly ?string $format = null,
        public readonly ?int $width = null,
        public readonly ?int $height = null,
        public readonly ?int $filesize = null,
    ) {
    }
}
