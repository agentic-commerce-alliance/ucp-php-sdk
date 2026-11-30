<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Capability\OAuthServerMetadata;
use Ucp\Sdk\Domain\Capability\PkceVerifier;
use Ucp\Sdk\Domain\Capability\ProtectedResourceMetadata;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Internal\Json;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Module\IdentityLinkingModule;
use Ucp\Sdk\Protocol\ProtocolPackRegistry;
use Ucp\Sdk\Repository\OAuthStateRepositoryInterface;
use Ucp\Sdk\Repository\Record\OAuthStateRecord;
use Ucp\Sdk\Service\ClockInterface;
use Ucp\Sdk\Service\RuntimeConfigResolverInterface;
use Ucp\Sdk\Service\SystemClock;
use Ucp\Sdk\Symfony\Bridge\SymfonyHttpBridge;

/**
 * Spec-compliant Identity Linking / OAuth 2.0 + mandatory PKCE (`S256`) controller:
 * - `GET /.well-known/oauth-protected-resource` (RFC 9728)
 * - `GET /.well-known/oauth-authorization-server` (RFC 8414)
 * - `GET|POST /ucp/v1/oauth/authorize` (PKCE S256 required)
 * - `POST /ucp/v1/oauth/token` (single-use hashed authorization code + PKCE verification)
 */
final readonly class OAuthController
{
    public function __construct(
        private RuntimeConfigResolverInterface $configs,
        private ProtocolPackRegistry $packs,
        private OAuthStateRepositoryInterface $oauthStates,
        private ?IdentityLinkingModule $identityLinking = null,
        private ClockInterface $clock = new SystemClock(),
    ) {
    }

    public function protectedResourceMetadata(Request $request): Response
    {
        $context = $this->requestContext($request);
        $document = $this->identityLinking !== null
            ? $this->identityLinking->protectedResourceMetadata($context)
            : $this->defaultProtectedResourceMetadata($context->config);

        return new Response(Json::encode($document), Response::HTTP_OK, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    public function authorizationServerMetadata(Request $request): Response
    {
        $context = $this->requestContext($request);
        $document = $this->identityLinking !== null
            ? $this->identityLinking->authorizationServerMetadata($context)
            : $this->defaultServerMetadata($context->config);

        return new Response(Json::encode($document), Response::HTTP_OK, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'public, max-age=300',
        ]);
    }

    public function authorize(Request $request): Response
    {
        $context = $this->requestContext($request);
        $params = $this->requestParams($request);

        $responseType = $this->param($params, 'response_type');
        $clientId = $this->param($params, 'client_id');
        $redirectUri = $this->param($params, 'redirect_uri');
        $codeChallenge = $this->param($params, 'code_challenge');
        $method = $this->param($params, 'code_challenge_method');
        $scope = $this->param($params, 'scope') ?? '';
        $state = $this->param($params, 'state');

        if ($responseType !== 'code' || $clientId === null || $redirectUri === null) {
            return $this->oauthError('invalid_request', 'Missing or unsupported response_type, client_id, or redirect_uri.');
        }

        if ($codeChallenge === null || $method !== 'S256') {
            return $this->oauthError('invalid_request', 'PKCE with code_challenge_method=S256 is required.');
        }

        $code = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $refreshToken = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $subjectPayload = Json::encode([
            'sub' => $this->param($params, 'subject') ?? 'anonymous',
            'challenge' => $codeChallenge,
            'redirect_uri' => $redirectUri,
            'scope' => $scope,
        ]);

        $expiresAt = $this->clock->now()->getTimestamp() + $context->config->oauth->authorizationCodeTtlSeconds;
        $this->oauthStates->save(
            new OAuthStateRecord($code, $clientId, $subjectPayload, $refreshToken, $expiresAt),
            $context->config->tenantId,
        );

        $issuer = $this->issuer($context->config);
        $query = array_filter([
            'code' => $code,
            'state' => $state,
            'iss' => $issuer,
        ], static fn (?string $value): bool => $value !== null);

        $separator = str_contains($redirectUri, '?') ? '&' : '?';

        return new Response('', Response::HTTP_FOUND, [
            'Location' => $redirectUri . $separator . http_build_query($query),
            'Cache-Control' => 'no-store',
        ]);
    }

    public function token(Request $request): Response
    {
        $context = $this->requestContext($request);
        $params = $this->requestParams($request);
        $grantType = $this->param($params, 'grant_type');

        if ($grantType !== 'authorization_code') {
            return $this->oauthError('unsupported_grant_type', 'Only grant_type=authorization_code is supported.');
        }

        $code = $this->param($params, 'code');
        $clientId = $this->param($params, 'client_id');
        $redirectUri = $this->param($params, 'redirect_uri');
        $codeVerifier = $this->param($params, 'code_verifier');

        if ($code === null || $clientId === null || $codeVerifier === null) {
            return $this->oauthError('invalid_request', 'code, client_id, and code_verifier are required.');
        }

        $record = $this->oauthStates->consume($code, $context->config->tenantId);

        if ($record === null || $record->clientId !== $clientId) {
            return $this->oauthError('invalid_grant', 'Authorization code is invalid, expired, or already used.');
        }

        $meta = json_decode($record->subject, true);

        if (! is_array($meta) || ! is_string($meta['challenge'] ?? null)) {
            return $this->oauthError('invalid_grant', 'Stored authorization code state is invalid.');
        }

        if ($redirectUri !== null && is_string($meta['redirect_uri'] ?? null) && $meta['redirect_uri'] !== $redirectUri) {
            return $this->oauthError('invalid_grant', 'redirect_uri does not match the authorization request.');
        }

        if (! PkceVerifier::verifyS256($codeVerifier, $meta['challenge'])) {
            return $this->oauthError('invalid_grant', 'PKCE code_verifier verification failed.');
        }

        $accessToken = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $response = [
            'access_token' => $accessToken,
            'token_type' => 'Bearer',
            'expires_in' => $context->config->oauth->authorizationCodeTtlSeconds,
        ];

        if ($record->refreshToken !== null) {
            $response['refresh_token'] = $record->refreshToken;
        }

        if (is_string($meta['scope'] ?? null) && $meta['scope'] !== '') {
            $response['scope'] = $meta['scope'];
        }

        return new Response(Json::encode($response), Response::HTTP_OK, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'no-store',
            'Pragma' => 'no-cache',
        ]);
    }

    private function requestContext(Request $request): RequestContext
    {
        $http = SymfonyHttpBridge::toSdkRequest($request, false);
        $config = $this->configs->resolve($http);
        $pack = $this->packs->get($config->protocol->primaryVersion);

        return new RequestContext(Transport::Rest, $http, $config, bin2hex(random_bytes(8)), $config->protocol->primaryVersion, $pack);
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultProtectedResourceMetadata(RuntimeConfig $config): array
    {
        $base = rtrim($config->protocol->baseUri, '/');

        return (new ProtectedResourceMetadata($base . '/ucp/v1', [$this->issuer($config)], []))->toWire();
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultServerMetadata(RuntimeConfig $config): array
    {
        $base = rtrim($config->protocol->baseUri, '/');

        return (new OAuthServerMetadata(
            $this->issuer($config),
            $base . '/ucp/v1/oauth/authorize',
            $base . '/ucp/v1/oauth/token',
            [],
        ))->toWire();
    }

    private function issuer(RuntimeConfig $config): string
    {
        return rtrim($config->oauth->issuer ?? $config->protocol->baseUri, '/');
    }

    /**
     * @return array<string, mixed>
     */
    private function requestParams(Request $request): array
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
    private function param(array $params, string $key): ?string
    {
        $value = $params[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function oauthError(string $error, string $description): Response
    {
        return new Response(
            Json::encode(['error' => $error, 'error_description' => $description]),
            Response::HTTP_BAD_REQUEST,
            ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store'],
        );
    }
}
