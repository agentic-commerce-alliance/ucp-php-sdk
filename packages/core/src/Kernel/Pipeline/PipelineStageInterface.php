<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Pipeline;

use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * One step of the request pipeline. Stages are discovered as a tagged iterable and sorted by
 * `order()`, so a slice adds a stage by registering a service, never by editing `UcpKernel`.
 *
 * A stage either returns a response itself, throws a `UcpErrorCodeProviderInterface` exception to
 * refuse the request, or calls `$next` with the (possibly changed) context. Every boundary renders
 * what is thrown below it, so an outer stage always receives a response and can, for example, sign it.
 */
interface PipelineStageInterface
{
    /**
     * Position in the pipeline; lower runs first. See `StageOrder`.
     */
    public function order(): int;

    /**
     * @param \Closure(RequestContext): TransportResponse $next
     */
    public function process(RequestContext $context, \Closure $next): TransportResponse;
}
