<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * One encoding of a media item (a WebP and a JPEG of the same image, an MP4 and a WebM of the
 * same video).
 */
final readonly class MediaSource
{
    public function __construct(
        public string $url,
        public ?string $mimeType = null,
        public ?string $format = null,
        public ?int $width = null,
        public ?int $height = null,
        public ?int $filesize = null,
    ) {
    }
}
