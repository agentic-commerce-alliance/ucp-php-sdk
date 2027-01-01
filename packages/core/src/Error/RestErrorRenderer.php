<?php

declare(strict_types=1);

namespace Ucp\Sdk\Error;

use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Internal\ErrorMessages;
use Ucp\Sdk\Internal\Json;

/**
 * Renders a transport-level failure as a REST response.
 *
 * The body is the spec's error shape: top-level `code`, `content` and optional `continue_url`
 * (`overview/index.md`, "Error Codes"). `messages` is added only when there are further details,
 * such as schema violations. Business outcomes (HTTP 200) are not rendered here; the response
 * envelope assembler owns them.
 */
final class RestErrorRenderer
{
    public function render(ProtocolError $error): HttpResponse
    {
        $descriptor = $error->descriptor;

        $body = [
            'code' => $descriptor->ucpCode,
            'content' => $error->content,
        ];

        if ($error->continueUrl !== null) {
            $body['continue_url'] = $error->continueUrl;
        }

        if ($error->details !== []) {
            $body['messages'] = ErrorMessages::fromDetails($error);
        }

        $headers = ['Content-Type' => 'application/json'] + $error->headers;

        if ($descriptor->retryAfterSeconds !== null) {
            $headers['Retry-After'] = (string) $descriptor->retryAfterSeconds;
        }

        return new HttpResponse($descriptor->httpStatus, $headers, Json::encode($body));
    }
}
