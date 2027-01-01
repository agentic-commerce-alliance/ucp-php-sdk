<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

use Ucp\Sdk\Domain\Common\Description;
use Ucp\Sdk\Domain\Common\Link;
use Ucp\Sdk\Domain\Common\Message;

/**
 * The answer to an {@see AskRequest} (`common/ask.json#/$defs/ask_response`).
 */
final class AskResult
{
    /**
     * @param Description   $answer   must have a plain rendering; html and markdown are optional alternatives
     * @param list<Link>    $links
     * @param list<Message> $messages
     */
    public function __construct(
        public readonly Description $answer,
        public readonly ?AskConversation $conversation = null,
        public readonly array $links = [],
        public readonly array $messages = [],
    ) {
        if ($answer->plain === null) {
            throw new \InvalidArgumentException('An answer needs a plain rendering.');
        }
    }
}
