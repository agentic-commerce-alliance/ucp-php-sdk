<?php

declare(strict_types=1);

namespace Ucp\Sdk\Service;

use Ucp\Sdk\Config\WebhookConfig;
use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Security\ValidatedProfileUri;

/**
 * Performs one HTTP POST for the webhook publisher.
 *
 * An implementation connects to `$target->resolveMap()`'s address instead of resolving the host
 * again (so the SSRF check cannot be bypassed by DNS rebinding), never follows redirects, keeps at
 * most `$config->maxResponseBodyBytes` of the answer, and throws on a connection or timeout
 * failure. The publisher treats a throw like a retryable server error.
 */
interface WebhookTransportInterface
{
    /**
     * @param array<string, string> $headers
     *
     * @throws \Throwable when no HTTP response arrived
     */
    public function post(ValidatedProfileUri $target, array $headers, string $body, WebhookConfig $config): HttpResponse;
}
