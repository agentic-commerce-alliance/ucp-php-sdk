<?php

declare(strict_types=1);

namespace Ucp\Sdk\Module;

use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Protocol\Version\Checkout\TokenizationWireReader;
use Ucp\Sdk\Provider\TokenizationProviderInterface;

/**
 * The tokenization handler API (`POST /tokenize`, `POST /detokenize`) for a business that issues
 * its own tokens. It is a payment handler API rather than a UCP capability, so it has no
 * `dev.ucp.*` id: the capability string is the handler's, supplied by the integrator.
 */
final class TokenizationModule implements CapabilityModuleInterface
{
    public const TOKENIZE = 'tokenize';

    public const DETOKENIZE = 'detokenize';

    private readonly TokenizationWireReader $reader;

    /**
     * @param string $capability the handler id this endpoint is published under (e.g. `com.example.tokenization`)
     */
    public function __construct(
        private readonly TokenizationProviderInterface $provider,
        private readonly string $capability,
    ) {
        $this->reader = new TokenizationWireReader();
    }

    public function capabilities(): array
    {
        return [$this->capability];
    }

    public function operations(): array
    {
        $payload = ['type' => 'object', 'additionalProperties' => true];

        return [
            new OperationDefinition(self::TOKENIZE, $this->capability, 'POST', '/tokenize', false, null, null, null, [], 'Exchange a payment credential for a token.', $payload),
            new OperationDefinition(self::DETOKENIZE, $this->capability, 'POST', '/detokenize', false, null, null, null, [], 'Redeem a token for its payment credential.', $payload),
        ];
    }

    public function execute(OperationCall $call, object|array $command, RequestContext $context): array
    {
        $payload = is_array($command) ? $command : [];

        return match ($call->operation) {
            self::TOKENIZE => ['token' => $this->provider->tokenize($this->reader->tokenize($payload), $context)],
            self::DETOKENIZE => $this->provider->detokenize($this->reader->detokenize($payload), $context),
            default => throw new \LogicException(sprintf('Operation "%s" does not belong to the tokenization module.', $call->operation)),
        };
    }
}
