<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * An image, video, external video or 3D model attached to a product or variant.
 *
 * `$type` is open (`image`, `video`, `external_video`, `model_3d`, or a value a later spec adds);
 * `$duration` is in seconds.
 */
final class Media
{
    /**
     * @param list<MediaSource> $sources
     */
    public function __construct(
        public readonly string $type,
        public readonly string $url,
        public readonly ?string $altText = null,
        public readonly ?string $name = null,
        public readonly ?int $width = null,
        public readonly ?int $height = null,
        public readonly ?int $duration = null,
        public readonly ?MediaPreview $preview = null,
        public readonly array $sources = [],
    ) {
    }
}
