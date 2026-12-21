<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * A still preview of a media item, such as the poster frame of a video.
 */
final class MediaPreview
{
    public function __construct(
        public readonly string $url,
        public readonly ?int $width = null,
        public readonly ?int $height = null,
    ) {
    }
}
