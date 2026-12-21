<?php

declare(strict_types=1);

namespace Ucp\Sdk\Error;

/**
 * The UCP error codes this SDK raises itself, spelled as they appear on the wire.
 *
 * The first block is the set the UCP overview registers (`overview/index.md#error-codes`) plus the
 * signature and profile codes `signatures.md` adds. The rest are SDK-level codes for conditions the
 * spec leaves open. Business rules of a capability (`out_of_stock`, `discount_invalid`, ...) are not
 * listed: their codes are free-form strings and travel through `BusinessOutcomeException`.
 */
enum ProtocolErrorCode: string
{
    case SignatureMissing = 'signature_missing';
    case SignatureInvalid = 'signature_invalid';
    case KeyNotFound = 'key_not_found';
    case DigestMismatch = 'digest_mismatch';
    case AlgorithmUnsupported = 'algorithm_unsupported';
    case InvalidProfileUrl = 'invalid_profile_url';
    case ProfileNotTrusted = 'profile_not_trusted';
    case ProfileUnreachable = 'profile_unreachable';
    case ProfileMalformed = 'profile_malformed';
    case VersionUnsupported = 'version_unsupported';
    case CapabilitiesIncompatible = 'capabilities_incompatible';
    case IdentityRequired = 'identity_required';
    case InsufficientScope = 'insufficient_scope';
    case NotFound = 'not_found';
    case IdempotencyConflict = 'idempotency_conflict';

    /** SDK-level: the body is larger than `SecurityConfig::$maxRequestBodyBytes`. */
    case PayloadTooLarge = 'payload_too_large';

    /** SDK-level: the request is well-formed JSON but violates the operation's schema. */
    case InvalidRequest = 'invalid_request';

    /** SDK-level: an unexpected fault. The message never carries details. */
    case InternalError = 'internal_error';

    /** SDK-level: the transport, protocol version, capability or route is not served here. */
    case EndpointNotFound = 'endpoint_not_found';

    /**
     * SDK-level: the caller is not allowed to see the resource, for example an embedded page load
     * no host authenticator accepted. Sent as `403`: the host's page token has no HTTP
     * authentication scheme to challenge with.
     */
    case AccessDenied = 'access_denied';

    /** SDK-level: the body is not parseable JSON. */
    case ParseError = 'parse_error';
    case RateLimited = 'rate_limited';
    case ServiceUnavailable = 'service_unavailable';
}
