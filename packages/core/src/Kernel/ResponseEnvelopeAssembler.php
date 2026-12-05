<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel;

use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Enum\UcpResponseStatus;
use Ucp\Sdk\Error\ProtocolError;
use Ucp\Sdk\Internal\ErrorMessages;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Protocol\ProtocolPackInterface;

/**
 * Wraps response bodies in the `ucp` envelope every non-discovery response carries.
 *
 * The top-level `ucp` key belongs to the protocol (version, capabilities, payment handlers,
 * status), never to business data. `status` appears only on errors: success is its default and the
 * spec's own examples omit it.
 */
final class ResponseEnvelopeAssembler
{
    /**
     * @param iterable<ResponseSealerInterface> $sealers run on success envelopes after `ucp` was added
     */
    public function __construct(
        private readonly ?PaymentHandlerSourceInterface $paymentHandlers = null,
        private readonly iterable $sealers = [],
    ) {
    }

    /**
     * @param array<array-key, mixed> $body the encoded response without its envelope
     *
     * @return array<array-key, mixed>
     */
    public function assemble(OperationDefinition $operation, array $body, RequestContext $context): array
    {
        $pack = $context->requirePack();
        $ucp = [
            'version' => $pack->version()->value,
            'capabilities' => $context->attribute(RequestContext::ATTR_NEGOTIATED_CAPABILITIES) ?? $this->capabilities($pack, $operation->capability),
        ];

        if ($operation->carriesPaymentHandlers) {
            $ucp['payment_handlers'] = $context->attribute(RequestContext::ATTR_PAYMENT_HANDLERS)
                ?? $this->paymentHandlers?->handlersFor($context)
                ?? JsonObject::empty();
        }

        $envelope = ['ucp' => $ucp] + $body;
        foreach ($this->sealers as $sealer) {
            $envelope = $sealer->seal($operation, $envelope, $context);
        }

        return $envelope;
    }

    /**
     * A business outcome: HTTP 200, `ucp.status = "error"`, and the failure as `messages[]`
     * (`common/types/error_response.json`).
     *
     * @return array<array-key, mixed>
     */
    public function assembleError(ProtocolError $error, UcpProtocolVersion $version, ?ProtocolPackInterface $pack = null, ?string $capability = null, mixed $capabilities = null): array
    {
        $ucp = [
            'version' => $version->value,
            'status' => UcpResponseStatus::Error->value,
        ];

        if ($capabilities !== null) {
            $ucp['capabilities'] = $capabilities;
        } elseif ($pack !== null && $capability !== null) {
            $ucp['capabilities'] = $this->capabilities($pack, $capability);
        }

        if ($error->messages !== []) {
            $messages = ErrorMessages::fromMessages($error);
        } else {
            $message = [
                'type' => 'error',
                'code' => $error->descriptor->ucpCode,
                'content' => $error->content,
                'severity' => $error->descriptor->severity->value,
            ];

            if ($error->path !== null) {
                $message['path'] = $error->path;
            }

            $messages = [$message];
        }

        $envelope = ['ucp' => $ucp, 'messages' => $messages];

        if ($error->continueUrl !== null) {
            $envelope['continue_url'] = $error->continueUrl;
        }

        return $envelope;
    }

    /**
     * @return JsonObject `{name: [{version}]}`
     */
    private function capabilities(ProtocolPackInterface $pack, string $capability): JsonObject
    {
        $known = UcpCapability::tryFrom($capability);
        $name = $known !== null ? $pack->mapCapabilityName($known) : $capability;

        return new JsonObject([$name => [['version' => $pack->version()->value]]]);
    }
}
