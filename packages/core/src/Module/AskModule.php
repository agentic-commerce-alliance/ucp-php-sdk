<?php

declare(strict_types=1);

namespace Ucp\Sdk\Module;

use Ucp\Sdk\Domain\Capability\AskRequest;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\Operation\VersionScopedModuleInterface;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\AskProviderInterface;

/**
 * `dev.ucp.common.ask`, natural-language questions to the business. It exists only in 2026-08-25;
 * see {@see LocationModule} for what that means on 2026-04-08.
 *
 * The operation is idempotent so that a repeated `Idempotency-Key` replays the stored answer: the
 * specification forbids adding a second turn to the conversation for a recognized duplicate. The key itself is only recommended, so a
 * call without one is never refused.
 */
final class AskModule implements VersionScopedModuleInterface
{
    public const ASK = 'ask_business';

    public function __construct(private readonly AskProviderInterface $provider)
    {
    }

    public function availableIn(): array
    {
        return [UcpProtocolVersion::V20260825];
    }

    public function capabilities(): array
    {
        return [UcpCapability::Ask->value];
    }

    public function operations(): array
    {
        return [
            new OperationDefinition(
                self::ASK,
                UcpCapability::Ask->value,
                'POST',
                '/ask',
                idempotent: true,
                requestSchema: 'common/ask.json#/$defs/ask_request',
                responseSchema: 'common/ask.json#/$defs/ask_response',
                description: 'Ask the Business a question about its resources, policies and services.',
                payloadSchema: ['type' => 'object', 'required' => ['query'], 'properties' => [
                    'query' => ['type' => 'string'],
                    'conversation' => ['type' => 'object'],
                    'ids' => ['type' => 'array', 'items' => ['type' => 'string']],
                    'context' => ['type' => 'object'],
                    'signals' => ['type' => 'object'],
                ]],
                toolArgument: 'ask',
                idempotencyKeyOptional: true,
            ),
        ];
    }

    public function execute(OperationCall $call, object|array $command, RequestContext $context): object
    {
        if ($command instanceof AskRequest) {
            return $this->provider->ask($command, $context);
        }

        throw new UcpProtocolException(ProtocolErrorCode::EndpointNotFound);
    }
}
