<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider;

use Ucp\Sdk\Domain\Capability\AskRequest;
use Ucp\Sdk\Domain\Capability\AskResult;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * The platform side of `dev.ucp.common.ask` (2026-08-25).
 */
interface AskProviderInterface
{
    /**
     * Answers a question without changing anything. The specification binds the implementation to:
     *
     * - Never change the state of a resource. When the question asks for an operation ("add two to
     *   my cart"), the answer says that it was not performed.
     * - Apply the normal access policy to every resource named in `$request->ids` and to retained
     *   conversation context, for the caller of this request. A replayed conversation id grants
     *   nothing.
     */
    public function ask(AskRequest $request, RequestContext $context): AskResult;
}
