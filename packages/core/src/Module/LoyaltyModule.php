<?php

declare(strict_types=1);

namespace Ucp\Sdk\Module;

use Ucp\Sdk\Domain\Capability\LoyaltyEnrichmentRequest;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Protocol\Version\Shared\AbstractLoyaltyCodec;
use Ucp\Sdk\Protocol\Version\V20260408\LoyaltyCodec as LoyaltyCodec20260408;
use Ucp\Sdk\Protocol\Version\V20260825\LoyaltyCodec as LoyaltyCodec20260825;
use Ucp\Sdk\Provider\LoyaltyProviderInterface;

/**
 * `dev.ucp.common.loyalty`. Loyalty is an extension, not an endpoint: it adds a top-level `loyalty`
 * map to the responses of catalog search and lookup, carts and checkouts. The module therefore has
 * no operation of its own. `enrich()` is the transport-neutral seam, applied to a response body by
 * `LoyaltyEnrichingModule`, which decorates whichever module owns the operation.
 */
final class LoyaltyModule implements CapabilityModuleInterface
{
    /**
     * @var array<string, AbstractLoyaltyCodec>
     */
    private array $codecs = [];

    /**
     * @param list<AbstractLoyaltyCodec> $codecs defaults to the codec of every version that defines the capability
     */
    public function __construct(
        private readonly LoyaltyProviderInterface $provider,
        array $codecs = [],
    ) {
        foreach ($codecs === [] ? [new LoyaltyCodec20260825(), new LoyaltyCodec20260408()] : $codecs as $codec) {
            $this->codecs[$codec->version()->value] = $codec;
        }
    }

    public function capabilities(): array
    {
        return [UcpCapability::Loyalty->value];
    }

    public function operations(): array
    {
        return [];
    }

    public function execute(OperationCall $call, object|array $command, RequestContext $context): object|array
    {
        throw new \LogicException(sprintf('The loyalty capability has no operation of its own; "%s" cannot be executed.', $call->operation));
    }

    /**
     * Adds the `loyalty` map for the claims in the request's `context.eligibility`. The provider
     * is not consulted when the buyer asserted no recognised claim, and a body is returned
     * unchanged when the provider recognises none.
     *
     * @param array<array-key, mixed> $body the encoded response body, without the `ucp` envelope
     *
     * @return array<array-key, mixed>
     */
    public function enrich(OperationCall $call, array $body, RequestContext $context): array
    {
        $codec = $this->codecs[$context->version()->value] ?? throw new UcpProtocolException(ProtocolErrorCode::EndpointNotFound);

        $claims = $codec->eligibilityClaims($call->payload);
        if ($claims === []) {
            return $body;
        }

        $memberships = $this->provider->memberships(new LoyaltyEnrichmentRequest($call->operation, $claims, $body), $context);

        return $codec->attach($body, array_intersect_key($memberships, array_flip($claims)));
    }
}
