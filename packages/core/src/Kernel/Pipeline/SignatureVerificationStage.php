<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Pipeline;

use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Domain\Security\AgentKeyDirectory;
use Ucp\Sdk\Enum\SignaturePolicy;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Repository\SignatureNonceRepositoryInterface;
use Ucp\Sdk\Security\Rfc9421RequestVerifier;
use Ucp\Sdk\Security\SignatureVerificationService;
use Ucp\Sdk\Service\AgentKeyDirectoryFetcherInterface;
use Ucp\Sdk\Service\ClockInterface;
use Ucp\Sdk\Service\DiagnosticLoggerInterface;
use Ucp\Sdk\Service\NullDiagnosticLogger;
use Ucp\Sdk\Service\SystemClock;

/**
 * Verifies the RFC 9421 request signature against the `keys[]` of the platform profile fetched in
 * {@see AgentProfileStage}, the profile the `UCP-Agent` header names.
 *
 * The request identity the later stages act on is that profile, so it is the only key source. A
 * `Signature-Agent` member is never fetched: a key resolved through it proves control of that key
 * source, not of the `UCP-Agent` profile, and the UCP overview (Identity Resolution Algorithm)
 * leaves it to policy whether such a distinct identity suffices. This SDK's policy is that it does
 * not. When the member names the profile itself, its key set is the profile's `keys[]` anyway. A
 * signature that covers `signature-agent` is still verified over it as an ordinary component, and a
 * `web-bot-auth` signature must still name its key by RFC 7638 thumbprint.
 */
final class SignatureVerificationStage implements PipelineStageInterface
{
    /**
     * @param AgentKeyDirectoryFetcherInterface|null $keyDirectoryFetcher deprecated and ignored: keys
     *                                                                    are resolved through `UCP-Agent`
     *                                                                    only; kept so existing callers
     *                                                                    still construct the stage
     */
    public function __construct(
        private readonly ClockInterface $clock = new SystemClock(),
        private readonly DiagnosticLoggerInterface $logger = new NullDiagnosticLogger(),
        private readonly ?SignatureNonceRepositoryInterface $nonces = null,
        ?AgentKeyDirectoryFetcherInterface $keyDirectoryFetcher = null,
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
        $service = new SignatureVerificationService($verifier, $security, $this->clock, $this->logger, $this->nonces, tenantId: $context->config->tenantId);

        $result = $service->verifyResolving(
            $context->request,
            static fn (): AgentKeyDirectory => $context->platformProfile()->keys ?? new AgentKeyDirectory(''),
            $context->requestId,
        );

        return $next($context->withAttribute(RequestContext::ATTR_SIGNATURE_RESULT, $result));
    }
}
