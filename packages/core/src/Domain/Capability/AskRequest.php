<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

use Ucp\Sdk\Domain\Common\Context;
use Ucp\Sdk\Domain\Common\Signals;

/**
 * A natural-language question to the business (`common/ask.json#/$defs/ask_request`).
 */
final class AskRequest
{
    /**
     * @param AskConversation|null $conversation the conversation to continue; null starts a new one
     * @param list<string>         $ids          resources the question is about, such as a product, location, cart or order
     */
    public function __construct(
        public readonly string $query,
        public readonly ?AskConversation $conversation = null,
        public readonly array $ids = [],
        public readonly ?Context $context = null,
        public readonly ?Signals $signals = null,
    ) {
    }
}
