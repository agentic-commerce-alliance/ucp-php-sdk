<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\V20260825;

use Ucp\Sdk\Domain\Capability\AskConversation;
use Ucp\Sdk\Domain\Capability\AskRequest;
use Ucp\Sdk\Domain\Capability\AskResult;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Module\AskModule;
use Ucp\Sdk\Protocol\Version\Shared\WireInput;
use Ucp\Sdk\Protocol\WireDecoderInterface;
use Ucp\Sdk\Protocol\WireEncoderInterface;

/**
 * Wire codec of `dev.ucp.common.ask` (`schemas/common/ask.json`), which 2026-04-08 does not have.
 */
final class AskCodec implements WireDecoderInterface, WireEncoderInterface
{
    public function __construct(
        private readonly CommonCodec $common = new CommonCodec(),
    ) {
    }

    public function supports(OperationDefinition $operation): bool
    {
        return $operation->name === AskModule::ASK;
    }

    public function decode(OperationDefinition $operation, array $payload): object
    {
        $context = WireInput::optionalObject($payload, 'context', '');
        $signals = WireInput::optionalObject($payload, 'signals', '');

        return new AskRequest(
            WireInput::requiredString($payload, 'query', ''),
            $this->conversation(WireInput::optionalObject($payload, 'conversation', '')),
            WireInput::stringList($payload, 'ids', ''),
            $context === null ? null : $this->common->decodeContext($context, '/context'),
            $signals === null ? null : $this->common->decodeSignals($signals),
        );
    }

    public function encode(OperationDefinition $operation, object $result): array
    {
        if (! $result instanceof AskResult) {
            throw new \LogicException(sprintf('Operation "%s" cannot encode %s.', $operation->name, $result::class));
        }

        $body = ['answer' => $this->common->encodeDescription($result->answer)];

        if ($result->conversation !== null) {
            $body['conversation'] = ['id' => $result->conversation->id];
            if ($result->conversation->expiresAt !== null) {
                $body['conversation']['expires_at'] = $result->conversation->expiresAt;
            }
        }

        if ($result->links !== []) {
            $body['links'] = array_map($this->common->encodeLink(...), $result->links);
        }

        if ($result->messages !== []) {
            $body['messages'] = array_map($this->common->encodeMessage(...), $result->messages);
        }

        return $body;
    }

    /**
     * @param array<string, mixed>|null $conversation
     */
    private function conversation(?array $conversation): ?AskConversation
    {
        if ($conversation === null) {
            return null;
        }

        return new AskConversation(
            WireInput::nonEmptyString($conversation, 'id', '/conversation'),
            WireInput::optionalString($conversation, 'expires_at', '/conversation'),
        );
    }
}
