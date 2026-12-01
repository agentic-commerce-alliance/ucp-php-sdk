<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Bridge;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Ucp\Sdk\Domain\Capability\OAuthAuthorizationDecision;
use Ucp\Sdk\Domain\Capability\OAuthAuthorizationRequest;
use Ucp\Sdk\Domain\Capability\OAuthGrant;
use Ucp\Sdk\Domain\Capability\PkceVerifier;
use Ucp\Sdk\Internal\Json;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\IdentityLinkingAuthorizationInterface;
use Ucp\Sdk\Repository\OAuthStateRepositoryInterface;
use Ucp\Sdk\Repository\Record\OAuthStateRecord;
use Ucp\Sdk\Service\ClockInterface;

/**
 * The authorization code flow behind `OAuthController`, registered only when the host provides an
 * {@see IdentityLinkingAuthorizationInterface}. It owns PKCE `S256` and the single-use, hashed
 * authorization code bound to its client and `redirect_uri`; the host owns clients, buyers and tokens.
 *
 * @internal
 */
final class OAuthAuthorizationFlow
{
    private const INVALID_CODE = 'Authorization code is invalid, expired, or already used.';

    public function __construct(
        private readonly IdentityLinkingAuthorizationInterface $authorization,
        private readonly OAuthStateRepositoryInterface $oauthStates,
        private readonly ClockInterface $clock,
    ) {
    }

    public function authorize(Request $request, RequestContext $context): Response
    {
        $params = self::requestParams($request);
        $clientId = self::param($params, 'client_id');
        $redirectUri = self::param($params, 'redirect_uri');

        // RFC 6749 section 4.1.2.1: an unknown client or redirect_uri is reported to the user agent,
        // never to the redirect_uri.
        if ($clientId === null || $redirectUri === null) {
            return self::oauthError('invalid_request', 'client_id and redirect_uri are required.');
        }

        if (! $this->authorization->isRedirectUriAllowed($clientId, $redirectUri, $context)) {
            return self::oauthError('invalid_request', 'redirect_uri is not registered for this client.');
        }

        $authorizationRequest = new OAuthAuthorizationRequest($clientId, $redirectUri, self::param($params, 'scope') ?? '', self::param($params, 'state'));
        if (self::param($params, 'response_type') !== 'code') {
            return $this->redirect($authorizationRequest, ['error' => 'unsupported_response_type'], $context);
        }

        $codeChallenge = self::param($params, 'code_challenge');

        if ($codeChallenge === null || self::param($params, 'code_challenge_method') !== 'S256') {
            return $this->redirect($authorizationRequest, [
                'error' => 'invalid_request',
                'error_description' => 'PKCE with code_challenge_method=S256 is required.',
            ], $context);
        }

        return $this->answer($this->authorization->authorize($authorizationRequest, $context), $authorizationRequest, $codeChallenge, $context);
    }

    public function token(Request $request, RequestContext $context): Response
    {
        $params = self::requestParams($request);

        if (self::param($params, 'grant_type') !== 'authorization_code') {
            return self::oauthError('unsupported_grant_type', 'Only grant_type=authorization_code is supported.');
        }

        $code = self::param($params, 'code');
        $clientId = self::param($params, 'client_id');
        $redirectUri = self::param($params, 'redirect_uri');
        $codeVerifier = self::param($params, 'code_verifier');

        // Every code was issued for a redirect_uri, so RFC 6749 section 4.1.3 makes it mandatory here.
        if ($code === null || $clientId === null || $redirectUri === null || $codeVerifier === null) {
            return self::oauthError('invalid_request', 'code, client_id, redirect_uri, and code_verifier are required.');
        }

        $grant = $this->redeem($code, $clientId, $redirectUri, $codeVerifier, $context);

        if (is_string($grant)) {
            return self::oauthError('invalid_grant', $grant);
        }

        return new Response(Json::encode($this->authorization->issueTokens($grant, $context)->toWire()), Response::HTTP_OK, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'no-store',
            'Pragma' => 'no-cache',
        ]);
    }

    private function answer(OAuthAuthorizationDecision $decision, OAuthAuthorizationRequest $request, string $codeChallenge, RequestContext $context): Response
    {
        if ($decision->interactionUri !== null) {
            return new Response('', Response::HTTP_FOUND, ['Location' => $decision->interactionUri, 'Cache-Control' => 'no-store']);
        }

        if ($decision->subject === null) {
            return $this->redirect($request, ['error' => $decision->error ?? 'access_denied', 'error_description' => $decision->errorDescription], $context);
        }

        $code = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->oauthStates->save(
            new OAuthStateRecord($code, $request->clientId, Json::encode([
                'sub' => $decision->subject,
                'challenge' => $codeChallenge,
                'redirect_uri' => $request->redirectUri,
                'scope' => $decision->scope ?? $request->scope,
            ]), null, $this->clock->now()->getTimestamp() + $context->config->oauth->authorizationCodeTtlSeconds),
            $context->config->tenantId,
        );

        return $this->redirect($request, ['code' => $code], $context);
    }

    /**
     * @return OAuthGrant|string the grant, or why the code cannot be redeemed
     */
    private function redeem(string $code, string $clientId, string $redirectUri, string $codeVerifier, RequestContext $context): OAuthGrant|string
    {
        $record = $this->oauthStates->consume($code, $context->config->tenantId);
        $stored = $record !== null && $record->clientId === $clientId ? self::storedCode($record) : null;

        if ($stored === null) {
            return self::INVALID_CODE;
        }

        if ($stored['redirect_uri'] !== $redirectUri) {
            return 'redirect_uri does not match the authorization request.';
        }

        if (! PkceVerifier::verifyS256($codeVerifier, $stored['challenge'])) {
            return 'PKCE code_verifier verification failed.';
        }

        return new OAuthGrant($stored['sub'], $clientId, $stored['scope']);
    }

    /**
     * @return array{sub: string, challenge: string, redirect_uri: string, scope: string}|null
     */
    private static function storedCode(OAuthStateRecord $record): ?array
    {
        $meta = json_decode($record->subject, true);

        if (! is_array($meta)) {
            return null;
        }

        $stored = [];

        foreach (['sub', 'challenge', 'redirect_uri', 'scope'] as $key) {
            $stored[$key] = $meta[$key] ?? ($key === 'scope' ? '' : null);

            if (! is_string($stored[$key])) {
                return null;
            }
        }

        /** @var array{sub: string, challenge: string, redirect_uri: string, scope: string} $stored */
        return $stored;
    }

    /**
     * An authorization response (RFC 6749 section 4.1.2) carrying the client's `state` and `iss`
     * (RFC 9207).
     *
     * @param array<string, string|null> $params
     */
    private function redirect(OAuthAuthorizationRequest $request, array $params, RequestContext $context): Response
    {
        $params['state'] = $request->state;
        $params['iss'] = rtrim($context->config->oauth->issuer ?? $context->config->protocol->baseUri, '/');
        $query = http_build_query(array_filter($params, static fn (?string $value): bool => $value !== null));
        $separator = str_contains($request->redirectUri, '?') ? '&' : '?';

        return new Response('', Response::HTTP_FOUND, [
            'Location' => $request->redirectUri . $separator . $query,
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function requestParams(Request $request): array
    {
        $contentType = strtolower((string) $request->headers->get('Content-Type', ''));

        if (str_contains($contentType, 'application/json')) {
            $decoded = json_decode($request->getContent(), true);

            if (is_array($decoded)) {
                /** @var array<string, mixed> $decoded */
                return $decoded;
            }
        }

        /** @var array<string, mixed> $merged */
        $merged = array_merge($request->query->all(), $request->request->all());

        return $merged;
    }

    /**
     * @param array<string, mixed> $params
     */
    private static function param(array $params, string $key): ?string
    {
        $value = $params[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private static function oauthError(string $error, string $description): Response
    {
        return new Response(
            Json::encode(['error' => $error, 'error_description' => $description]),
            Response::HTTP_BAD_REQUEST,
            ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store'],
        );
    }
}
