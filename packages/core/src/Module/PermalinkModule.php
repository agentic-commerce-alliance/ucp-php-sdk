<?php

declare(strict_types=1);

namespace Ucp\Sdk\Module;

use Ucp\Sdk\Domain\Capability\PermalinkRedirect;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\ConfiguredCapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Protocol\Version\Shared\AbstractPermalinkCodec;
use Ucp\Sdk\Protocol\Version\Shared\PermalinkMalformedException;
use Ucp\Sdk\Protocol\Version\V20260408\PermalinkCodec as PermalinkCodec20260408;
use Ucp\Sdk\Protocol\Version\V20260825\PermalinkCodec as PermalinkCodec20260825;
use Ucp\Sdk\Provider\PermalinkProviderInterface;

/**
 * `dev.ucp.shopping.permalink`. A permalink is a browser `GET` that answers `303 See Other`, bound
 * on the Business's own `config.endpoint`, so it is not a JSON operation of the `/ucp/v1` API and
 * the module offers none. The registry still learns the capability from it, which is what puts it
 * in the profile; the HTTP edge calls `redirect()` for the permalink route.
 */
final class PermalinkModule implements ConfiguredCapabilityModuleInterface
{
    /**
     * @var array<string, AbstractPermalinkCodec>
     */
    private array $codecs = [];

    /**
     * @param list<AbstractPermalinkCodec> $codecs defaults to the codec of every version that defines the capability
     */
    public function __construct(
        private readonly PermalinkProviderInterface $provider,
        array $codecs = [],
    ) {
        foreach ($codecs === [] ? [new PermalinkCodec20260825(), new PermalinkCodec20260408()] : $codecs as $codec) {
            $this->codecs[$codec->version()->value] = $codec;
        }
    }

    public function capabilities(): array
    {
        return [UcpCapability::Permalink->value];
    }

    public function operations(): array
    {
        return [];
    }

    public function execute(OperationCall $call, object|array $command, RequestContext $context): object|array
    {
        throw new \LogicException(sprintf('The permalink capability has no JSON operation; "%s" cannot be executed.', $call->operation));
    }

    /**
     * The `config` object of the capability declaration for the request's protocol version.
     *
     * @return array{endpoint: string}
     */
    public function capabilityConfig(RequestContext $context): array
    {
        return $this->codec($context)->encodeConfig($this->provider->endpoint($context));
    }

    /**
     * Resolves a permalink request. A malformed permalink is never an error page: it lands on the
     * provider's fallback, as the spec requires.
     *
     * @param string $itemsPath the path segment after the endpoint that carries the compact items
     * @param string $rawQuery  the raw, still percent-encoded query string
     */
    public function redirect(string $itemsPath, string $rawQuery, RequestContext $context): PermalinkRedirect
    {
        try {
            $intent = $this->codec($context)->decodeRequest($itemsPath, $rawQuery);
        } catch (PermalinkMalformedException) {
            return $this->provider->fallback($context);
        }

        return $this->provider->resolve($intent, $context);
    }

    private function codec(RequestContext $context): AbstractPermalinkCodec
    {
        return $this->codecs[$context->version()->value] ?? throw new UcpProtocolException(ProtocolErrorCode::EndpointNotFound);
    }
}
