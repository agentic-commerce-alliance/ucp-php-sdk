<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Pipeline;

use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Domain\Profile\PlatformProfile;
use Ucp\Sdk\Domain\Security\AgentKeyDirectory;
use Ucp\Sdk\Enum\SignaturePolicy;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Repository\SignatureNonceRepositoryInterface;
use Ucp\Sdk\Security\ParsedSignature;
use Ucp\Sdk\Security\Rfc9421RequestVerifier;
use Ucp\Sdk\Security\SignatureAgentHeader;
use Ucp\Sdk\Security\SignatureNonceStoreInterface;
use Ucp\Sdk\Security\SignatureVerificationService;
use Ucp\Sdk\Service\AgentKeyDirectoryFetcherInterface;
use Ucp\Sdk\Service\ClockInterface;
use Ucp\Sdk\Service\DiagnosticLoggerInterface;
use Ucp\Sdk\Service\NullDiagnosticLogger;
use Ucp\Sdk\Service\SystemClock;

/**
 * Verifies the RFC 9421 request signature against keys from `Signature-Agent` (when present) or
 * the platform profile fetched in {@see AgentProfileStage}.
 */
final class SignatureVerificationStage implements PipelineStageInterface
{
    public function __construct(
        private readonly ClockInterface $clock = new SystemClock(),
        private readonly DiagnosticLoggerInterface $logger = new NullDiagnosticLogger(),
        private readonly ?SignatureNonceRepositoryInterface $nonces = null,
        private readonly ?AgentKeyDirectoryFetcherInterface $keyDirectoryFetcher = null,
    ) {
    }

    public function order(): int
    {
        return StageOrder::SIGNATURE;
    }

    public function process(RequestContext $context, \Closure $next): TransportResponse
    {
        $security = $context->config->security;

        if ($security->signaturePolicy === SignaturePolicy::Off) {
            return $next($context);
        }

        $verifier = new Rfc9421RequestVerifier($this->clock, $security->signatureMaxLifetimeSeconds);
        $nonceStore = $this->nonceStore($context->config->tenantId);
        $service = new SignatureVerificationService($verifier, $security, $this->clock, $this->logger, $nonceStore);

        $result = $service->verifyResolving(
            $context->request,
            fn (): AgentKeyDirectory => $this->resolveKeyDirectory($context, $verifier),
            $context->requestId,
        );

        return $next($context->withAttribute(RequestContext::ATTR_SIGNATURE_RESULT, $result));
    }

    /**
     * The keys to verify against: the `Signature-Agent` member a signature names, or the profile's.
     *
     * A signature names the member that vouches for it in its covered component
     * `"signature-agent";key="<member>"` (RFC 9421 section 2.1.2); UCP makes that the signature's
     * own label, which is the fallback when the component is not covered. It is never simply the
     * first member of the dictionary. The first signature in `Signature-Input` order whose member
     * exists decides.
     */
    private function resolveKeyDirectory(RequestContext $context, Rfc9421RequestVerifier $verifier): AgentKeyDirectory
    {
        $profile = $context->attribute(RequestContext::ATTR_PLATFORM_PROFILE);
        $profileKeys = $profile instanceof PlatformProfile ? $profile->keys : new AgentKeyDirectory('');
        $signatureAgent = $context->header('Signature-Agent');

        if ($signatureAgent === null || trim($signatureAgent) === '' || $this->keyDirectoryFetcher === null) {
            return $profileKeys;
        }

        $url = $this->memberUrl(SignatureAgentHeader::parse($signatureAgent), $verifier, $context);

        if ($url === null || ($profile instanceof PlatformProfile && $url === $profile->uri)) {
            return $profileKeys;
        }

        return $this->keyDirectoryFetcher->fetch($url, $context->config);
    }

    /**
     * @param array<string, array{url: string, type: ?string}> $members
     */
    private function memberUrl(array $members, Rfc9421RequestVerifier $verifier, RequestContext $context): ?string
    {
        foreach ($verifier->signatures($context->request) as $signature) {
            $url = $members[self::memberOf($signature)]['url'] ?? '';

            if ($url !== '') {
                return $url;
            }
        }

        return null;
    }

    private static function memberOf(ParsedSignature $signature): string
    {
        foreach ($signature->components as $component) {
            if ($component->name === 'signature-agent' && $component->key() !== null) {
                return $component->key();
            }
        }

        return $signature->label;
    }

    private function nonceStore(?string $tenantId): ?SignatureNonceStoreInterface
    {
        $repository = $this->nonces;

        if ($repository === null) {
            return null;
        }

        return new class ($repository, $tenantId) implements SignatureNonceStoreInterface {
            public function __construct(
                private readonly SignatureNonceRepositoryInterface $repository,
                private readonly ?string $tenantId,
            ) {
            }

            public function consume(string $scope, string $keyId, string $nonce, \DateTimeImmutable $expiresAt): bool
            {
                return $this->repository->saveIfNew($scope, $keyId, $nonce, $expiresAt->getTimestamp(), $this->tenantId);
            }
        };
    }
}
