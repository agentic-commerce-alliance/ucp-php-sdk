<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Operation;

use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * A binding whose transport carries valid requests that name no operation.
 *
 * An A2A message may hold natural-language text only; the transport schema allows it, so it is
 * answered rather than refused. The dispatch stage asks before {@see TransportBindingInterface::resolve()}
 * and sends the reply as is when one comes back.
 */
interface DirectReplyBindingInterface extends TransportBindingInterface
{
    /**
     * Returns null when the request names an operation, or is malformed, so that resolve() handles it.
     */
    public function directReply(RequestContext $context): ?HttpResponse;
}
