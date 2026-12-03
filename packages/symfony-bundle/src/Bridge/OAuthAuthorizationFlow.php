<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Bridge;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Ucp\Sdk\Domain\Capability\OAuthAuthorizationDecision;
use Ucp\Sdk\Domain\Capability\OAuthAuthorizationRequest;
use Ucp\Sdk\Domain\Capability\OAuthClientCredentials;
use Ucp\Sdk\Domain\Capability\OAuthGrant;
use Ucp\Sdk\Domain\Capability\OAuthRefreshRequest;
use Ucp\Sdk\Domain\Capability\OAuthRevocationRequest;
use Ucp\Sdk\Domain\Capability\OAuthServerMetadata;
use Ucp\Sdk\Domain\Capability\OAuthTokenResponse;
use Ucp\Sdk\Enum\OAuthClientAuthMethod;
use Ucp\Sdk\Enum\OAuthRevocationOutcome;
use Ucp\Sdk\Internal\Json;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\IdentityLinkingAuthorizationInterface;
use Ucp\Sdk\Provider\IdentityLinkingRefreshInterface;
use Ucp\Sdk\Repository\OAuthStateRepositoryInterface;
use Ucp\Sdk\Repository\Record\OAuthStateRecord;
use Ucp\Sdk\Security\PkceVerifier;
use Ucp\Sdk\Service\ClockInterface;

/**
 * The authorization code flow behind `OAuthController`, registered only when the host provides an
 * {@see IdentityLinkingAuthorizationInterface}. It owns PKCE `S256`, the single-use, hashed
 * authorization code bound to its client and `redirect_uri`, and reading the client's credentials at
 * the token endpoint; the host owns clients and checks their credentials, buyers and tokens. The
 * refresh token grant is served only with an {@see IdentityLinkingRefreshInterface}. Token
 * revocation (RFC 7009) authenticates the client the same way and leaves the token to the host.
 *
 * @internal
 */
final class OAuthAuthorizationFlow
{
    private const INVALID_CODE = 'Authorization code is invalid, expired, or already used.';
    private const ONE_METHOD = 'Use exactly one client authentication method.';
    private const JWT_BEARER = 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer';
    private const AUTHORIZATION_CODE = 'authorization_code';
    private const REFRESH_TOKEN = 'refresh_token';
    private const ACCESS_TOKEN = 'access_token';

    public function __construct(
        private readonly IdentityLinkingAuthorizationInterface $authorization,
        private readonly OAuthStateRepositoryInterface $oauthStates,
        private readonly ClockInterface $clock,
        private readonly ?IdentityLinkingRefreshInterface $refresh = null,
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

    public function token(Request $request, RequestContext $context, OAuthServerMetadata $metadata): Response
    {
        $params = self::requestParams($request);
        $grantType = self::param($params, 'grant_type');

        if (! $this->servesGrant($grantType, $metadata)) {
            return self::oauthError('unsupported_grant_type', sprintf('grant_type must be one of: %s.', implode(', ', $this->servedGrants($metadata))));
        }

        $clientId = $this->authenticateClient($request, $params, $metadata->tokenEndpointAuthMethodsSupported, $context);

        if ($clientId instanceof Response) {
            return $clientId;
        }

        $tokens = $grantType === self::REFRESH_TOKEN
            ? $this->refreshTokens($params, $clientId, $context)
            : $this->exchangeCode($params, $clientId, $context);

        if ($tokens instanceof Response) {
            return $tokens;
        }

        return new Response(Json::encode($tokens->toWire()), Response::HTTP_OK, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'no-store',
            'Pragma' => 'no-cache',
        ]);
    }

    /**
     * Token revocation (RFC 7009), authenticated with the methods the token endpoint accepts, as UCP
     * identity linking requires.
     */
    public function revoke(Request $request, RequestContext $context, OAuthServerMetadata $metadata): Response
    {
        $params = self::requestParams($request);
        $clientId = $this->authenticateClient($request, $params, $metadata->tokenEndpointAuthMethodsSupported, $context);

        if ($clientId instanceof Response) {
            return $clientId;
        }

        $token = self::param($params, 'token');

        if ($token === null) {
            return self::oauthError('invalid_request', 'token is required.');
        }

        $hint = self::param($params, 'token_type_hint');
        $outcome = $this->authorization->revokeToken(new OAuthRevocationRequest(
            $token,
            $clientId,
            $hint === self::ACCESS_TOKEN || $hint === self::REFRESH_TOKEN ? $hint : null,
        ), $context);

        return match ($outcome) {
            OAuthRevocationOutcome::Revoked => new Response('', Response::HTTP_OK, ['Cache-Control' => 'no-store']),
            OAuthRevocationOutcome::IssuedToAnotherClient => self::oauthError('invalid_grant', 'The token was issued to another client.'),
            OAuthRevocationOutcome::UnsupportedTokenType => self::oauthError('unsupported_token_type', 'This token type cannot be revoked.'),
        };
    }

    /**
     * @param array<string, mixed> $params
     */
    private function exchangeCode(array $params, string $clientId, RequestContext $context): OAuthTokenResponse|Response
    {
        $code = self::param($params, 'code');
        $redirectUri = self::param($params, 'redirect_uri');
        $codeVerifier = self::param($params, 'code_verifier');

        // Every code was issued for a redirect_uri, so RFC 6749 section 4.1.3 makes it mandatory here.
        if ($code === null || $redirectUri === null || $codeVerifier === null) {
            return self::oauthError('invalid_request', 'code, redirect_uri, and code_verifier are required.');
        }

        $grant = $this->redeem($code, $clientId, $redirectUri, $codeVerifier, $context);

        return is_string($grant) ? self::oauthError('invalid_grant', $grant) : $this->authorization->issueTokens($grant, $context);
    }

    /**
     * @param array<string, mixed> $params
     */
    private function refreshTokens(array $params, string $clientId, RequestContext $context): OAuthTokenResponse|Response
    {
        $refreshToken = self::param($params, 'refresh_token');

        if ($refreshToken === null || $this->refresh === null) {
            return self::oauthError('invalid_request', 'refresh_token is required.');
        }

        return $this->refresh->refreshTokens(new OAuthRefreshRequest($refreshToken, $clientId, self::param($params, 'scope')), $context)
            ?? self::oauthError('invalid_grant', 'Refresh token is invalid, expired, revoked, or was issued to another client.');
    }

    /**
     * A grant is served when the metadata advertises it and the bundle can redeem it: the refresh
     * token grant only with an {@see IdentityLinkingRefreshInterface}.
     */
    private function servesGrant(?string $grantType, OAuthServerMetadata $metadata): bool
    {
        return $grantType !== null && in_array($grantType, $this->servedGrants($metadata), true);
    }

    /**
     * @return list<string>
     */
    private function servedGrants(OAuthServerMetadata $metadata): array
    {
        $redeemable = $this->refresh === null ? [self::AUTHORIZATION_CODE] : [self::AUTHORIZATION_CODE, self::REFRESH_TOKEN];

        return array_values(array_intersect($redeemable, $metadata->grantTypesSupported));
    }

    /**
     * The id of the client the host authenticated, or the `invalid_request` / `invalid_client` answer.
     *
     * @param array<string, mixed> $params
     * @param list<string> $authMethods
     */
    private function authenticateClient(Request $request, array $params, array $authMethods, RequestContext $context): string|Response
    {
        $credentials = self::credentials($request, $params);
        $basic = self::basicHeader($request) !== null;

        if (is_string($credentials)) {
            return $credentials === self::ONE_METHOD
                ? self::oauthError('invalid_request', $credentials)
                : $this->invalidClient($credentials, $basic, $context);
        }

        if (! in_array($credentials->method->value, $authMethods, true)) {
            return $this->invalidClient(sprintf('Client authentication method %s is not supported.', $credentials->method->value), $basic, $context);
        }

        $clientId = $this->authorization->authenticateClient($credentials, $context);

        if ($clientId === null) {
            return $this->invalidClient('Client authentication failed.', $basic, $context);
        }

        // The body's client_id, not the credential's: with Basic the two can differ.
        $requestedClientId = self::param($params, 'client_id');

        if ($requestedClientId !== null && $requestedClientId !== $clientId) {
            return $this->invalidClient('client_id does not match the authenticated client.', $basic, $context);
        }

        return $clientId;
    }

    /**
     * The credentials of the one method the request uses (RFC 6749 section 2.3), or why there is none.
     *
     * @param array<string, mixed> $params
     */
    private static function credentials(Request $request, array $params): OAuthClientCredentials|string
    {
        $basic = self::basicHeader($request);
        $inBody = array_filter([
            self::param($params, 'client_secret'),
            self::param($params, 'client_assertion_type') ?? self::param($params, 'client_assertion'),
        ], static fn (?string $value): bool => $value !== null);

        if (count($inBody) + ($basic === null ? 0 : 1) > 1) {
            return self::ONE_METHOD;
        }

        return $basic === null ? self::bodyCredentials($params) : self::basicCredentials($basic);
    }

    /**
     * The credentials of `Authorization: Basic`, `''` when the scheme carries none, or `null` when the
     * request does not use the scheme.
     */
    private static function basicHeader(Request $request): ?string
    {
        $authorization = trim((string) $request->headers->get('Authorization', ''));

        return preg_match('/^Basic(?:\s+(.*))?$/is', $authorization, $match) === 1 ? ($match[1] ?? '') : null;
    }

    /**
     * `client_secret_post`, `private_key_jwt` or `none`, whichever the body carries.
     *
     * @param array<string, mixed> $params
     */
    private static function bodyCredentials(array $params): OAuthClientCredentials|string
    {
        $clientId = self::param($params, 'client_id');
        $secret = self::param($params, 'client_secret');
        $assertionType = self::param($params, 'client_assertion_type');
        $assertion = self::param($params, 'client_assertion');

        if ($secret !== null) {
            return $clientId === null ? 'client_id is required with client_secret.' : new OAuthClientCredentials(OAuthClientAuthMethod::ClientSecretPost, $clientId, $secret);
        }

        if ($assertionType !== null || $assertion !== null) {
            return $assertionType === self::JWT_BEARER && $assertion !== null
                ? new OAuthClientCredentials(OAuthClientAuthMethod::PrivateKeyJwt, $clientId, clientAssertion: $assertion)
                : 'client_assertion must be a JWT with client_assertion_type ' . self::JWT_BEARER . '.';
        }

        return $clientId === null ? 'Client authentication is required.' : new OAuthClientCredentials(OAuthClientAuthMethod::None, $clientId);
    }

    /**
     * RFC 6749 section 2.3.1: the client id and secret are form-encoded, then joined by `:` and
     * base64-encoded as in RFC 7617.
     */
    private static function basicCredentials(string $encoded): OAuthClientCredentials|string
    {
        $decoded = base64_decode($encoded, true);
        $separator = is_string($decoded) ? strpos($decoded, ':') : false;

        if (! is_string($decoded) || $separator === false || $separator === 0) {
            return 'The Basic authorization header is malformed.';
        }

        return new OAuthClientCredentials(
            OAuthClientAuthMethod::ClientSecretBasic,
            urldecode(substr($decoded, 0, $separator)),
            urldecode(substr($decoded, $separator + 1)),
        );
    }

    /**
     * RFC 6749 section 5.2: `401`, and a `Basic` challenge when the client tried that scheme.
     */
    private function invalidClient(string $description, bool $basic, RequestContext $context): Response
    {
        $response = self::oauthError('invalid_client', $description, Response::HTTP_UNAUTHORIZED);

        if ($basic) {
            $realm = rtrim($context->config->oauth->issuer ?? $context->config->protocol->baseUri, '/');
            $response->headers->set('WWW-Authenticate', sprintf('Basic realm="%s"', addcslashes($realm, '"\\')));
        }

        return $response;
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

    private static function oauthError(string $error, string $description, int $status = Response::HTTP_BAD_REQUEST): Response
    {
        return new Response(
            Json::encode(['error' => $error, 'error_description' => $description]),
            $status,
            ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store'],
        );
    }
}
