<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Pipeline;

use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Security\Exception\SignatureInvalidException;
use Ucp\Sdk\Security\StructuredFields;
use Ucp\Sdk\Service\AgentProfileFetcherInterface;

/**
 * Reads `UCP-Agent: profile="<url>"` (or, without that header, the profile URL a transport
 * carried in its own envelope, such as MCP `meta["ucp-agent"].profile`), fetches and decodes that platform profile, and checks the
 * version it declares against the version the route serves.
 *
 * Failures keep their own catalog codes: a missing or unusable URL is `invalid_profile_url`, a
 * host the runtime does not trust `profile_not_trusted`, an unreachable one `profile_unreachable`,
 * an unreadable document `profile_malformed`, and a spent discovery budget `service_unavailable`
 * with a retry delay. The decoded profile travels on as a request attribute.
 */
final class AgentProfileStage implements PipelineStageInterface
{
    public function __construct(
        private readonly AgentProfileFetcherInterface $fetcher,
        private readonly PlatformVersionGuard $versionGuard,
    ) {
    }

    public function order(): int
    {
        return StageOrder::AGENT_PROFILE;
    }

    public function process(RequestContext $context, \Closure $next): TransportResponse
    {
        $header = $context->header('UCP-Agent');
        $carried = $context->attribute(RequestContext::ATTR_AGENT_PROFILE_URI);
        $uri = ($header === null || trim($header) === '') && is_string($carried) ? $carried : $this->profileUri($header);
        $profile = $this->fetcher->fetch($uri, $context->config, $context->requirePack()->profileCodec());

        $this->versionGuard->assertPlatformVersion($context, $profile->version);

        return $next($context->withAttribute(RequestContext::ATTR_PLATFORM_PROFILE, $profile));
    }

    private function profileUri(?string $header): string
    {
        if ($header === null || trim($header) === '') {
            throw new UcpProtocolException(ProtocolErrorCode::InvalidProfileUrl, 'The UCP-Agent header is missing.');
        }

        try {
            $members = StructuredFields::splitDictionary($header);
        } catch (SignatureInvalidException) {
            throw new UcpProtocolException(ProtocolErrorCode::InvalidProfileUrl, 'The UCP-Agent header is malformed.');
        }

        foreach ($members as $member) {
            if (preg_match('/^profile\s*=\s*(.+)$/', $member, $matches) !== 1) {
                continue;
            }

            $uri = StructuredFields::unquote(trim($matches[1]));

            if ($uri !== null && $uri !== '') {
                return $uri;
            }
        }

        throw new UcpProtocolException(ProtocolErrorCode::InvalidProfileUrl, 'The UCP-Agent header carries no profile="<url>" member.');
    }
}
