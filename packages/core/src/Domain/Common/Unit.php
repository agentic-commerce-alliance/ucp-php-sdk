<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * A unit of measure: a UN/CEFACT code (`C62` for pieces, `KGM` for kilograms), the number of
 * decimal places a value in this unit carries and the text a buyer sees.
 */
final class Unit
{
    public function __construct(
        public readonly string $code,
        public readonly string $displayText,
        public readonly int $scale = 0,
    ) {
        if (trim($code) === '') {
            throw new \InvalidArgumentException('A unit needs a code.');
        }

        if ($scale < 0 || $scale > 15) {
            throw new \InvalidArgumentException('A unit scale is between 0 and 15.');
        }

        if ($code === 'C62' && $scale !== 0) {
            throw new \InvalidArgumentException('Pieces (C62) are counted in whole numbers; their scale is 0.');
        }
    }
}
