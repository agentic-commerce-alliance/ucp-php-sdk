<?php

declare(strict_types=1);

namespace Ucp\Sdk\Error;

/**
 * The one table that says how each UCP error code is carried on REST and on JSON-RPC.
 *
 * Statuses and JSON-RPC codes come from the UCP overview's error tables (`overview/index.md`,
 * "Error Codes") and `signatures.md`; the same tables ship in 2026-04-08 and 2026-08-25. Codes the
 * spec does not tabulate (`payload_too_large`, `invalid_request`, `internal_error`,
 * `endpoint_not_found`, `parse_error`) use the closest standard HTTP status and JSON-RPC 2.0
 * reserved code.
 */
final class ProtocolErrorCatalog
{
    private const JSON_RPC_SERVER_ERROR = -32000;
    private const JSON_RPC_DISCOVERY_ERROR = -32001;

    /**
     * @var array<string, ProtocolErrorDescriptor>|null
     */
    private static ?array $descriptors = null;

    /**
     * @throws \InvalidArgumentException when the code is neither registered nor a business code
     */
    public static function forCode(ProtocolErrorCode|string $code): ProtocolErrorDescriptor
    {
        $descriptor = self::tryForCode($code);

        if ($descriptor === null) {
            throw new \InvalidArgumentException(sprintf('"%s" is not a registered UCP error code.', $code instanceof ProtocolErrorCode ? $code->value : $code));
        }

        return $descriptor;
    }

    public static function tryForCode(ProtocolErrorCode|string $code): ?ProtocolErrorDescriptor
    {
        $value = $code instanceof ProtocolErrorCode ? $code->value : $code;

        return self::table()[$value] ?? null;
    }

    /**
     * A free-form, capability-defined business code: HTTP 200, `ucp.status = "error"`.
     */
    public static function business(string $code, MessageSeverity $severity = MessageSeverity::Unrecoverable): ProtocolErrorDescriptor
    {
        $registered = self::tryForCode($code);

        if ($registered !== null && $registered->isBusinessOutcome) {
            return $registered;
        }

        return new ProtocolErrorDescriptor($code, 200, null, $severity, true, 'The operation could not be completed.');
    }

    /**
     * Turns whatever was thrown into the error to render. Anything that does not name a UCP code
     * becomes `internal_error` with the catalog's generic wording, so no detail leaks.
     */
    public static function resolve(\Throwable $failure): ProtocolError
    {
        if ($failure instanceof BusinessOutcomeException) {
            $descriptor = self::business($failure->errorCode, $failure->severity);

            return new ProtocolError($descriptor, $failure->getMessage(), $failure->continueUrl, $failure->path, [], $failure->messages());
        }

        if ($failure instanceof UcpProtocolException) {
            return self::fromProtocolException($failure);
        }

        if ($failure instanceof UcpErrorCodeProviderInterface) {
            $descriptor = self::tryForCode($failure->ucpErrorCode());

            if ($descriptor !== null && $descriptor->ucpCode !== ProtocolErrorCode::InternalError->value) {
                return new ProtocolError($descriptor, self::contentOf($failure, $descriptor));
            }
        }

        return self::internal();
    }

    public static function internal(): ProtocolError
    {
        $descriptor = self::forCode(ProtocolErrorCode::InternalError);

        return new ProtocolError($descriptor, $descriptor->defaultContent);
    }

    private static function fromProtocolException(UcpProtocolException $failure): ProtocolError
    {
        $descriptor = self::forCode($failure->errorCode);

        if ($failure->retryAfterSeconds !== null) {
            $descriptor = $descriptor->withRetryAfter($failure->retryAfterSeconds);
        }

        if ($failure->errorCode === ProtocolErrorCode::InternalError) {
            return new ProtocolError($descriptor, $descriptor->defaultContent);
        }

        $headers = $failure instanceof BearerChallengeException ? ['WWW-Authenticate' => $failure->challenge] : [];

        return new ProtocolError($descriptor, self::contentOf($failure, $descriptor), $failure->continueUrl, null, $failure->details, headers: $headers);
    }

    private static function contentOf(\Throwable $failure, ProtocolErrorDescriptor $descriptor): string
    {
        $message = trim($failure->getMessage());

        return $message === '' ? $descriptor->defaultContent : $message;
    }

    /**
     * @return array<string, ProtocolErrorDescriptor>
     */
    private static function table(): array
    {
        if (self::$descriptors !== null) {
            return self::$descriptors;
        }

        $unrecoverable = MessageSeverity::Unrecoverable;
        $rows = [
            self::row(ProtocolErrorCode::SignatureMissing, 401, self::JSON_RPC_SERVER_ERROR, 'A required request signature is missing.'),
            self::row(ProtocolErrorCode::SignatureInvalid, 401, self::JSON_RPC_SERVER_ERROR, 'The request signature could not be verified.'),
            self::row(ProtocolErrorCode::KeyNotFound, 401, self::JSON_RPC_SERVER_ERROR, 'The signing key was not found in the signer\'s published key set.'),
            self::row(ProtocolErrorCode::DigestMismatch, 400, -32600, 'The request body does not match its Content-Digest.'),
            self::row(ProtocolErrorCode::AlgorithmUnsupported, 400, -32600, 'The signature algorithm is not supported.'),
            self::row(ProtocolErrorCode::InvalidProfileUrl, 400, self::JSON_RPC_DISCOVERY_ERROR, 'The UCP-Agent profile URL is missing or invalid.'),
            new ProtocolErrorDescriptor(ProtocolErrorCode::IdentityRequired->value, 401, self::JSON_RPC_SERVER_ERROR, MessageSeverity::RequiresBuyerReview, false, 'User identity is required for this operation.'),
            new ProtocolErrorDescriptor(ProtocolErrorCode::InsufficientScope->value, 403, self::JSON_RPC_SERVER_ERROR, MessageSeverity::RequiresBuyerReview, false, 'The access token lacks a scope this operation requires.'),
            self::row(ProtocolErrorCode::ProfileNotTrusted, 403, self::JSON_RPC_SERVER_ERROR, 'The platform profile is not trusted by this business.'),
            self::row(ProtocolErrorCode::ProfileUnreachable, 424, self::JSON_RPC_DISCOVERY_ERROR, 'The platform profile could not be fetched.'),
            self::row(ProtocolErrorCode::ProfileMalformed, 422, self::JSON_RPC_DISCOVERY_ERROR, 'The platform profile is not valid.'),
            self::row(ProtocolErrorCode::VersionUnsupported, 422, self::JSON_RPC_DISCOVERY_ERROR, 'The protocol version is not supported by this endpoint.'),
            self::row(ProtocolErrorCode::IdempotencyConflict, 409, self::JSON_RPC_SERVER_ERROR, 'The Idempotency-Key was already used with a different request.'),
            self::row(ProtocolErrorCode::PayloadTooLarge, 413, -32600, 'The request body is too large.'),
            self::row(ProtocolErrorCode::InvalidRequest, 422, -32602, 'The request is not valid.'),
            self::row(ProtocolErrorCode::InternalError, 500, -32603, 'An internal error occurred.'),
            self::row(ProtocolErrorCode::EndpointNotFound, 404, -32601, 'This endpoint is not available.'),
            self::row(ProtocolErrorCode::AccessDenied, 403, self::JSON_RPC_SERVER_ERROR, 'Access to this resource is denied.'),
            self::row(ProtocolErrorCode::RateLimited, 429, self::JSON_RPC_SERVER_ERROR, 'Too many requests. Retry later.'),
            self::row(ProtocolErrorCode::ServiceUnavailable, 503, self::JSON_RPC_SERVER_ERROR, 'The service is temporarily unavailable. Retry later.'),
            self::row(ProtocolErrorCode::ParseError, 400, -32700, 'The request body is not valid JSON.'),
            new ProtocolErrorDescriptor(ProtocolErrorCode::CapabilitiesIncompatible->value, 200, null, $unrecoverable, true, 'No compatible capabilities in the intersection.'),
            new ProtocolErrorDescriptor(ProtocolErrorCode::NotFound->value, 200, null, $unrecoverable, true, 'The resource was not found.'),
        ];

        $table = [];

        foreach ($rows as $row) {
            $table[$row->ucpCode] = $row;
        }

        return self::$descriptors = $table;
    }

    private static function row(ProtocolErrorCode $code, int $httpStatus, int $jsonRpcCode, string $content): ProtocolErrorDescriptor
    {
        return new ProtocolErrorDescriptor($code->value, $httpStatus, $jsonRpcCode, MessageSeverity::Unrecoverable, false, $content);
    }
}
