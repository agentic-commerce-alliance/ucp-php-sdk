<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Operation;

use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * Maps one transport's wire format to and from transport-neutral operation calls.
 *
 * A binding knows routes, bodies and framing; it knows nothing about capabilities. Registering one
 * is how a transport gains the operations every module declares.
 */
interface TransportBindingInterface
{
    public function transport(): Transport;

    /**
     * @throws \Ucp\Sdk\Error\UcpProtocolException when the request names no operation or has a malformed body
     */
    public function resolve(RequestContext $context): OperationCall;

    public function render(RequestContext $context, OperationResult $result): HttpResponse;
}
