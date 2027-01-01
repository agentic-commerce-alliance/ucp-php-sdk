<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Operation;

use Ucp\Sdk\Domain\Cart\Cart;
use Ucp\Sdk\Domain\Checkout\Checkout;
use Ucp\Sdk\Enum\UcpResponseStatus;
use Ucp\Sdk\Error\BusinessOutcomeException;
use Ucp\Sdk\Error\ProtocolError;
use Ucp\Sdk\Error\ProtocolErrorCatalog;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\ResourceNotFoundException;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Kernel\ResponseEnvelopeAssembler;
use Ucp\Sdk\Protocol\SchemaDirection;
use Ucp\Sdk\Service\SchemaValidatorInterface;

/**
 * Runs one operation for any transport: validate, decode, execute, encode, wrap.
 *
 * Business outcomes (a missing resource, an out-of-stock line) come back as an HTTP 200 result with
 * `ucp.status = "error"`. Transport failures are thrown and rendered by the kernel.
 */
final class UcpOperationBus
{
    public function __construct(
        private readonly OperationRegistry $operations,
        private readonly SchemaValidatorInterface $validator,
        private readonly ResponseEnvelopeAssembler $envelopes,
    ) {
    }

    public function execute(OperationCall $call, RequestContext $context): OperationResult
    {
        $definition = $this->served($call, $context);
        $pack = $context->requirePack();
        $context = $context->withOperationName($definition->name);

        try {
            $this->validate($context, $definition, SchemaDirection::Request, $call->wirePayload ?? $call->payload);

            $decoder = $pack->wireDecoder();
            $command = $decoder->supports($definition) ? $decoder->decode($definition, $call->payload) : $call->payload;

            $result = $this->operations->moduleFor($definition)->execute($call, $command, $context);
        } catch (ResourceNotFoundException|BusinessOutcomeException $outcome) {
            return $this->businessOutcome($definition, ProtocolErrorCatalog::resolve($outcome), $context);
        }

        $encoder = $pack->wireEncoder();
        $embedded = $result instanceof Checkout || $result instanceof Cart ? $result->embedded : null;

        if (is_object($result)) {
            if (! $encoder->supports($definition)) {
                throw new \LogicException(sprintf('Operation "%s" returned an object but protocol pack %s has no encoder for it.', $definition->name, $pack->version()->value));
            }

            $result = $encoder->encode($definition, $result);
        }

        $body = $this->envelopes->assemble($definition, $result, $context, $embedded);
        $this->validate($context, $definition, SchemaDirection::Response, $body);

        return new OperationResult($definition, $body, $definition->successStatus);
    }

    /**
     * The operation the call names, when this request may run it: registered, available in the
     * request's protocol version and not excluded by `enabledCapabilities`. Anything else is
     * `endpoint_not_found`, the same answer as a route nobody registered.
     */
    public function served(OperationCall $call, RequestContext $context): OperationDefinition
    {
        $definition = $this->operations->get($call->operation);

        if ($definition === null || ! $this->operations->isServed($definition, $context->version(), $context->config->protocol->enabledCapabilities)) {
            throw new UcpProtocolException(ProtocolErrorCode::EndpointNotFound);
        }

        return $definition;
    }

    private function businessOutcome(OperationDefinition $definition, ProtocolError $error, RequestContext $context): OperationResult
    {
        $pack = $context->requirePack();
        $body = $this->envelopes->assembleError($error, $pack->version(), $pack, $definition->capability, $context->attribute(RequestContext::ATTR_NEGOTIATED_CAPABILITIES));

        return new OperationResult($definition, $body, 200, UcpResponseStatus::Error);
    }

    private function validate(RequestContext $context, OperationDefinition $definition, SchemaDirection $direction, mixed $payload): void
    {
        $request = $direction === SchemaDirection::Request;

        if (($request ? $definition->requestSchema : $definition->responseSchema) === null) {
            return;
        }

        $pack = $context->requirePack();
        $violations = $this->validator->validate($pack->version(), $pack->resolveOperationSchema($definition->name, $direction), $payload);

        if ($violations === []) {
            return;
        }

        throw new UcpProtocolException(
            $request ? ProtocolErrorCode::InvalidRequest : ProtocolErrorCode::InternalError,
            $request ? 'The request does not match the operation schema.' : sprintf('Response for "%s" violates its schema.', $definition->name),
            null,
            null,
            array_map(static fn ($violation): array => ['path' => $violation->path, 'content' => $violation->message], $violations),
        );
    }
}
