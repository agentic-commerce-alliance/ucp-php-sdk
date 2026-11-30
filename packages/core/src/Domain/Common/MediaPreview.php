<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * A still preview of a media item, such as the poster frame of a video.
 */
final readonly class MediaPreview
{
    public function __construct(
        public string $url,
        public ?int $width = null,
        public ?int $height = null,
    ) {
    }
}
