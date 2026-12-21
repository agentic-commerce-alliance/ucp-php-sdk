<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security;

use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Domain\Security\ManagedSigningKey;
use Ucp\Sdk\Service\ClockInterface;
use Ucp\Sdk\Service\SystemClock;

/**
 * Signs an outgoing response with RFC 9421.
 *
 * The UCP spec covers `@status`, and `content-digest` with `content-type` when there is a
 * body, with `created` and `keyid` and no `alg`. Binding the signature to the request it
 * answers through `;req` components (`@method`, `@target-uri`) is a stronger guarantee the
 * spec does not require, so it is opt-in.
 */
final class Rfc9421ResponseSigner
{
    public function __construct(
        private readonly ClockInterface $clock = new SystemClock(),
        private readonly HttpMessageSigner $signer = new HttpMessageSigner(),
        private readonly ContentDigestService $digests = new ContentDigestService(),
        private readonly SignatureComponentResolver $resolver = new SignatureComponentResolver(),
        private readonly bool $bindToRequest = false,
    ) {
    }

    /**
     * @param HttpRequest|null $request the request being answered; required when `$bindToRequest` is on
     */
    public function sign(HttpResponse $response, ManagedSigningKey $key, ?HttpRequest $request = null, string $label = 'sig1'): HttpResponse
    {
        $headers = array_change_key_case($response->headers, CASE_LOWER);
        $identifiers = ['"@status"'];

        if ($response->body !== '') {
            $headers['content-digest'] = $this->digests->compute($response->body);
            $identifiers[] = '"content-digest"';
            $identifiers[] = '"content-type"';
        }

        if ($this->bindToRequest) {
            $identifiers[] = '"@method";req';
            $identifiers[] = '"@target-uri";req';
        }

        $requestHeaders = $request === null ? [] : array_change_key_case($request->headers, CASE_LOWER);
        $lines = [];
        foreach ($identifiers as $identifier) {
            $component = SignatureHeaderParser::parseComponent($identifier);
            $lines[] = [$identifier, $this->resolver->resolveResponse($response->statusCode, $headers, $request, $requestHeaders, $component)];
        }

        $params = sprintf('(%s);created=%d;keyid="%s"', implode(' ', $identifiers), $this->clock->now()->getTimestamp(), addcslashes($key->kid, '"\\'));
        $signature = $this->signer->sign(SignatureBase::render($lines, $params), $key);

        $headers['signature-input'] = sprintf('%s=%s', $label, $params);
        $headers['signature'] = sprintf('%s=:%s:', $label, base64_encode($signature));

        return new HttpResponse($response->statusCode, $headers, $response->body);
    }
}
