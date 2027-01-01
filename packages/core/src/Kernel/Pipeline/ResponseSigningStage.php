<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Pipeline;

use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Domain\Security\ManagedSigningKey;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Repository\ManagedSigningKeyRepositoryInterface;
use Ucp\Sdk\Repository\Record\SigningKeyRecord;
use Ucp\Sdk\Repository\Record\SigningKeyStatus;
use Ucp\Sdk\Security\Rfc9421ResponseSigner;
use Ucp\Sdk\Service\ClockInterface;
use Ucp\Sdk\Service\SystemClock;

/**
 * Signs outgoing HTTP responses with RFC 9421 when `SecurityConfig::$responseSigningEnabled` is on.
 *
 * Sits outside {@see IdempotencyStage} (550 < 600) so replayed responses receive a fresh signature.
 */
final class ResponseSigningStage implements PipelineStageInterface
{
    public function __construct(
        private readonly ManagedSigningKeyRepositoryInterface $keys,
        private readonly ClockInterface $clock = new SystemClock(),
        private readonly ?Rfc9421ResponseSigner $signer = null,
    ) {
    }

    public function order(): int
    {
        return StageOrder::RESPONSE_SIGNING;
    }

    public function process(RequestContext $context, \Closure $next): TransportResponse
    {
        $response = $next($context);

        if (! $context->config->security->responseSigningEnabled) {
            return $response;
        }

        $key = $this->activeSigningKey($context);
        $signer = $this->signer ?? new Rfc9421ResponseSigner($this->clock);
        $signed = $signer->sign($response->response, $key, $context->request);

        return new TransportResponse($response->transport, $signed);
    }

    private function activeSigningKey(RequestContext $context): ManagedSigningKey
    {
        $records = array_values(array_filter(
            $this->keys->active($context->config->tenantId),
            static fn (SigningKeyRecord $record): bool => $record->status === SigningKeyStatus::Active,
        ));

        $preferred = $context->config->signingKeys->defaultKid;
        $selected = null;

        foreach ($records as $record) {
            if ($record->kid === $preferred) {
                $selected = $record;
                break;
            }
        }

        $selected ??= $records[0] ?? null;

        if ($selected === null) {
            throw new UcpProtocolException(ProtocolErrorCode::InternalError, 'No active signing key is available for response signing.');
        }

        $algorithm = SignatureAlgorithm::tryFrom($selected->algorithm);

        if ($algorithm === null) {
            throw new UcpProtocolException(ProtocolErrorCode::InternalError, sprintf('Active signing key "%s" uses unsupported algorithm "%s".', $selected->kid, $selected->algorithm));
        }

        return new ManagedSigningKey(
            $selected->kid,
            $algorithm,
            $selected->publicKeyPem,
            $selected->privateKeyPem,
            $selected->status->value,
            $selected->createdAt !== null ? new \DateTimeImmutable('@' . $selected->createdAt) : null,
            $selected->retireAt !== null ? new \DateTimeImmutable('@' . $selected->retireAt) : null,
        );
    }
}
