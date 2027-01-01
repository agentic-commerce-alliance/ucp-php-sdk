<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider;

use Ucp\Sdk\Domain\Checkout\DetokenizeCommand;
use Ucp\Sdk\Domain\Checkout\TokenizeCommand;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * Back end of the tokenization handler API (`handlers/tokenization/openapi.json`): issue a token for
 * a credential and redeem it. The host owns token storage; the SDK never persists credentials.
 */
interface TokenizationProviderInterface
{
    /**
     * @return string the token
     */
    public function tokenize(TokenizeCommand $command, RequestContext $context): string;

    /**
     * @return array<string, mixed> the credential (`payment_credential.json`)
     */
    public function detokenize(DetokenizeCommand $command, RequestContext $context): array;
}
