<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security;

use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Security\ManagedSigningKey;
use Ucp\Sdk\Security\Exception\SignatureInvalidException;
use Ucp\Sdk\Service\ClockInterface;
use Ucp\Sdk\Service\SystemClock;

/**
 * Signs an outgoing request with RFC 9421, for webhooks and for agent-side use.
 *
 * `alg` is never emitted. The key determines the algorithm, and a verifier that resolves the
 * key by `keyid` gains nothing from a second statement of it while a mismatched or unfamiliar
 * name only gives it a reason to reject.
 */
final class Rfc9421RequestSigner
{
    public function __construct(
        private readonly ClockInterface $clock = new SystemClock(),
        private readonly HttpMessageSigner $signer = new HttpMessageSigner(),
        private readonly ContentDigestService $digests = new ContentDigestService(),
        private readonly SignatureComponentResolver $resolver = new SignatureComponentResolver(),
    ) {
    }

    /**
     * The component set the UCP spec gives a request: `@method`, `@authority`, `@path`, plus
     * `@query`, `ucp-agent`, `signature-agent`, `idempotency-key` when present, and
     * `content-digest` with `content-type` when there is a body.
     *
     * @return list<string> component identifiers, ready for {@see self::sign()}
     */
    public function defaultComponents(HttpRequest $request, string $label = 'sig1'): array
    {
        $headers = $this->lowercase($request->headers);
        $components = ['"@method"', '"@authority"', '"@path"'];

        if (parse_url($request->absoluteUri, PHP_URL_QUERY) !== null) {
            $components[] = '"@query"';
        }

        if (isset($headers['ucp-agent'])) {
            $components[] = '"ucp-agent"';
        }

        if (isset($headers['signature-agent'])) {
            $components[] = sprintf('"signature-agent";key="%s"', $label);
        }

        if (isset($headers['idempotency-key'])) {
            $components[] = '"idempotency-key"';
        }

        if ($request->body !== '') {
            $components[] = '"content-digest"';
            $components[] = '"content-type"';
        }

        return $components;
    }

    /**
     * @param list<string>|null $components identifiers to cover; the UCP default set when null
     * @param positive-int|null $expiresIn  seconds from now until `expires`, omitted when null
     *
     * @return array<string, string> the headers to add: `signature-input`, `signature` and,
     *                               when `content-digest` is covered and the request lacks one,
     *                               `content-digest`
     */
    public function sign(
        HttpRequest $request,
        ManagedSigningKey $key,
        ?array $components = null,
        string $label = 'sig1',
        ?int $expiresIn = null,
        ?string $nonce = null,
        ?string $tag = null,
    ): array {
        $covered = [];
        foreach ($components ?? $this->defaultComponents($request, $label) as $identifier) {
            $covered[] = SignatureHeaderParser::parseComponent($identifier);
        }

        $headers = $this->lowercase($request->headers);
        $added = [];

        foreach ($covered as $component) {
            if ($component->name === 'content-digest' && ! isset($headers['content-digest'])) {
                $headers['content-digest'] = $this->digests->compute($request->body);
                $added['content-digest'] = $headers['content-digest'];
            }
        }

        $lines = [];
        foreach ($covered as $component) {
            $lines[] = [$component->identifier, $this->resolver->resolveRequest($request, $component, $headers)];
        }

        $created = $this->clock->now()->getTimestamp();
        $params = sprintf(
            '(%s);created=%d%s;keyid="%s"%s%s',
            implode(' ', array_map(static fn (CoveredComponent $component): string => $component->identifier, $covered)),
            $created,
            $expiresIn === null ? '' : ';expires=' . ($created + $expiresIn),
            $this->quote($key->kid),
            $nonce === null ? '' : sprintf(';nonce="%s"', $this->quote($nonce)),
            $tag === null ? '' : sprintf(';tag="%s"', $this->quote($tag)),
        );

        $signature = $this->signer->sign(SignatureBase::render($lines, $params), $key);

        return $added + [
            'signature-input' => sprintf('%s=%s', $label, $params),
            'signature' => sprintf('%s=:%s:', $label, base64_encode($signature)),
        ];
    }

    private function quote(string $value): string
    {
        if (preg_match('/[\x00-\x1f\x7f-\xff]/', $value) === 1) {
            throw new SignatureInvalidException('A signature parameter must be printable ASCII.');
        }

        return addcslashes($value, '"\\');
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array<string, string>
     */
    private function lowercase(array $headers): array
    {
        return array_change_key_case($headers, CASE_LOWER);
    }
}
