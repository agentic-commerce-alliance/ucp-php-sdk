<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * An image, video, external video or 3D model attached to a product or variant.
 *
 * `$type` is open (`image`, `video`, `external_video`, `model_3d`, or a value a later spec adds);
 * `$duration` is in seconds.
 */
final readonly class Media
{
    /**
     * @param list<MediaSource> $sources
     */
    public function __construct(
        public string $type,
        public string $url,
        public ?string $altText = null,
        public ?string $name = null,
        public ?int $width = null,
        public ?int $height = null,
        public ?int $duration = null,
        public ?MediaPreview $preview = null,
        public array $sources = [],
    ) {
    }
}
