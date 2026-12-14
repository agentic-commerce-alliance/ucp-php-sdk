<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Pipeline;

use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * A stage that can render a business outcome in the request's transport framing.
 *
 * A business outcome a stage raises (`capabilities_incompatible` from negotiation, say) must reach
 * the caller in the same shape as one the operation returned: an A2A caller gets an agent message,
 * an MCP caller a tool result. The kernel asks the stages implementing this, in pipeline order, and
 * falls back to its own rendering when none answers.
 */
interface BusinessOutcomeRendererInterface
{
    /**
     * @param array<array-key, mixed> $envelope the UCP error envelope
     *
     * @return HttpResponse|null null when this stage cannot render for the request's transport
     */
    public function renderBusinessOutcome(RequestContext $context, array $envelope): ?HttpResponse;
}
