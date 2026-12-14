<?php

declare(strict_types=1);

/*
 * Untyped JSON bags the stable surface may keep, checked by UntypedJsonBagRule (`composer phpstan`).
 *
 * A bag is a property, parameter or return type whose array values are `mixed`:
 * `array<string, mixed>`, `list<array<string, mixed>>`, or a native `array` without a PHPDoc value
 * type. A new one fails the analysis, and so does an entry here that no longer matches a member, so
 * this list only shrinks. Every reason starts with a marker:
 *
 * - `spec-open:` the pinned schema leaves what the bag carries open, and the reason names the file
 *   under `packages/core/resources/schema/pinned/<version>/` (checked to exist). The bag holds the
 *   members the schema does not name, or the whole value of an object the schema does not shape.
 * - `external-open:` another specification leaves it open; the reason names the RFC or PSR.
 * - `wire:` the member is a whole wire document a codec reads or writes, not a domain value.
 * - `TODO: type before 1.0` the schema names the members and the domain type is missing. This is
 *   the backlog: type the member and delete the entry in the same change.
 */
return [
    // Ucp\Sdk\Domain\Capability
    'Ucp\\Sdk\\Domain\\Capability\\Location::$address' => 'TODO: type before 1.0. schemas/common/types/postal_address.json names every member; Ucp\\Sdk\\Domain\\Common\\Address models it.',
    'Ucp\\Sdk\\Domain\\Capability\\Location::$exceptionHours' => 'TODO: type before 1.0. schemas/common/types/exception_hour.json names opens, closes, title, valid_from and valid_through.',
    'Ucp\\Sdk\\Domain\\Capability\\Location::$extensions' => 'spec-open: schemas/common/types/location.json has additionalProperties: true; the named members are typed.',
    'Ucp\\Sdk\\Domain\\Capability\\Location::$hours' => 'TODO: type before 1.0. schemas/common/types/daily_hour.json names day, opens and closes.',
    'Ucp\\Sdk\\Domain\\Capability\\LocationLookupRequest::$filters' => 'TODO: type before 1.0. schemas/common/types/location_filter.json names hours, amenities and items; only the rest is open.',
    'Ucp\\Sdk\\Domain\\Capability\\LocationLookupRequest::$serves' => 'TODO: type before 1.0. schemas/common/types/location_serves.json names point (a GeoPoint) and address; only the rest is open.',
    'Ucp\\Sdk\\Domain\\Capability\\LocationSearchRequest::$filters' => 'TODO: type before 1.0. schemas/common/types/location_filter.json names hours, amenities and items; only the rest is open.',
    'Ucp\\Sdk\\Domain\\Capability\\LocationSearchRequest::$serves' => 'TODO: type before 1.0. schemas/common/types/location_serves.json names point (a GeoPoint) and address; only the rest is open.',
    'Ucp\\Sdk\\Domain\\Capability\\LoyaltyEnrichmentRequest::$response' => 'wire: the decoded response body of the operation being enriched, in the negotiated version.',
    'Ucp\\Sdk\\Domain\\Capability\\OAuthServerMetadata::toWire()' => 'wire: encodes the typed RFC 8414 metadata document.',
    'Ucp\\Sdk\\Domain\\Capability\\ProtectedResourceMetadata::toWire()' => 'wire: encodes the typed RFC 9728 metadata document.',

    // Ucp\Sdk\Domain\Catalog
    'Ucp\\Sdk\\Domain\\Catalog\\Product::$metadata' => 'spec-open: schemas/shopping/types/product.json declares metadata as an object without properties.',
    'Ucp\\Sdk\\Domain\\Catalog\\ProductVariant::$metadata' => 'spec-open: schemas/shopping/types/variant.json declares metadata as an object without properties.',
    'Ucp\\Sdk\\Domain\\Catalog\\SearchFilters::$extensions' => 'spec-open: schemas/shopping/types/search_filters.json has additionalProperties: true; categories and price are typed.',

    // Ucp\Sdk\Domain\Checkout
    'Ucp\\Sdk\\Domain\\Checkout\\Checkout::$extensions' => 'spec-open: schemas/shopping/checkout.json has additionalProperties: true; capabilities add their members there.',
    'Ucp\\Sdk\\Domain\\Checkout\\Checkout::$order' => 'TODO: type before 1.0. schemas/shopping/types/order_confirmation.json names id, label and permalink_url.',
    'Ucp\\Sdk\\Domain\\Checkout\\Checkout::$policies' => 'TODO: type before 1.0. schemas/common/types/policy.json items; Ucp\\Sdk\\Domain\\Common\\Policy models them.',
    'Ucp\\Sdk\\Domain\\Checkout\\CheckoutCompleteCommand::$extensions' => 'spec-open: schemas/shopping/checkout.json has additionalProperties: true; capabilities add their members there.',
    'Ucp\\Sdk\\Domain\\Checkout\\CheckoutCreateCommand::$extensions' => 'spec-open: schemas/shopping/checkout.json has additionalProperties: true; capabilities add their members there.',
    'Ucp\\Sdk\\Domain\\Checkout\\CheckoutUpdateCommand::$extensions' => 'spec-open: schemas/shopping/checkout.json has additionalProperties: true; capabilities add their members there.',
    'Ucp\\Sdk\\Domain\\Checkout\\PaymentHandlerDescriptor::$availableInstruments' => 'TODO: type before 1.0. schemas/common/types/available_payment_instrument.json names type and constraints.',
    'Ucp\\Sdk\\Domain\\Checkout\\PaymentHandlerDescriptor::$config' => 'spec-open: schemas/ucp.json $defs/entity declares config with additionalProperties: true, shaped by each handler.',
    'Ucp\\Sdk\\Domain\\Checkout\\PaymentHandlerDescriptor::toWire()' => 'wire: encodes the typed payment handler entry of the profile.',
    'Ucp\\Sdk\\Domain\\Checkout\\PaymentInstrument::$credential' => 'spec-open: schemas/common/types/payment_credential.json names only the type discriminator and has additionalProperties: true.',
    'Ucp\\Sdk\\Domain\\Checkout\\PaymentInstrument::$extra' => 'spec-open: schemas/common/types/payment_instrument.json has additionalProperties: true; the named members are typed.',
    'Ucp\\Sdk\\Domain\\Checkout\\PaymentInstrumentDisplay::$extra' => 'spec-open: schemas/common/types/payment_instrument.json declares display as an object without properties.',
    'Ucp\\Sdk\\Domain\\Checkout\\TokenizeCommand::$credential' => 'spec-open: schemas/common/types/payment_credential.json names only the type discriminator and has additionalProperties: true.',

    // Ucp\Sdk\Domain\Common
    'Ucp\\Sdk\\Domain\\Common\\ActionInstance::$config' => 'spec-open: schemas/common/types/actions.json $defs/instance declares config with additionalProperties: true, defined by the action type.',
    'Ucp\\Sdk\\Domain\\Common\\Buyer::$extensions' => 'spec-open: schemas/shopping/types/buyer.json has additionalProperties: true; the named members are typed.',
    'Ucp\\Sdk\\Domain\\Common\\ConsentPurpose::$segments' => 'TODO: type before 1.0. schemas/shopping/buyer_consent.json $defs/consent_segment names granted, source and description.',
    'Ucp\\Sdk\\Domain\\Common\\Context::$extensions' => 'spec-open: schemas/common/types/context.json has additionalProperties: true; the named members are typed.',
    'Ucp\\Sdk\\Domain\\Common\\JsonObject::$members' => 'spec-open: schemas/ucp.json, the wrapper for its open objects ($defs/members, $defs/entity config, the registry maps), which keeps an empty one {} on the wire.',
    'Ucp\\Sdk\\Domain\\Common\\JsonObject::toArray()' => 'spec-open: schemas/ucp.json, the wrapper for its open objects ($defs/members, $defs/entity config, the registry maps), which keeps an empty one {} on the wire.',
    'Ucp\\Sdk\\Domain\\Common\\Policy::$extensions' => 'spec-open: schemas/common/types/policy.json has additionalProperties: true; the named members are typed.',
    'Ucp\\Sdk\\Domain\\Common\\Signals::$values' => 'spec-open: schemas/common/types/signals.json has additionalProperties: true and keys every signal by reverse-DNS name.',

    // Ucp\Sdk\Domain\Profile
    'Ucp\\Sdk\\Domain\\Profile\\ProfileEntity::$members' => 'spec-open: schemas/ucp.json $defs/entity is extended per entity type (service, capability, payment handler) and by vendors; the shared members are typed.',
    'Ucp\\Sdk\\Domain\\Profile\\ProfileEntity::toArray()' => 'wire: encodes the profile registry entry as published.',

    // Ucp\Sdk\Domain\Security
    'Ucp\\Sdk\\Domain\\Security\\AgentKeyDirectory::fromArray($payload)' => 'wire: decodes and validates a fetched JWK Set document (RFC 7517 section 5).',
    'Ucp\\Sdk\\Domain\\Security\\MandateVerificationResult::$claims' => 'external-open: RFC 7519 section 4, a JWT claims set takes any claim names; these are the disclosed mandate claims.',
    'Ucp\\Sdk\\Domain\\Security\\PublicSigningKey::fromJwk($entry)' => 'wire: decodes and validates one JWK (RFC 7517).',
    'Ucp\\Sdk\\Domain\\Security\\PublicSigningKey::tryFromJwk($entry)' => 'wire: decodes and validates one JWK (RFC 7517).',

    // Ucp\Sdk\Error
    'Ucp\\Sdk\\Error\\JsonRpcErrorRenderer::renderBusinessOutcome($envelope)' => 'wire: the encoded response envelope that becomes the MCP structuredContent.',

    // Ucp\Sdk\Provider
    'Ucp\\Sdk\\Provider\\Extension\\OrderWebhookEnricherInterface::extend()' => 'spec-open: schemas/shopping/order.json does not close the order object; these are the members it does not name.',
    'Ucp\\Sdk\\Provider\\Extension\\PaymentMandateVerifierInterface::verify($checkout)' => 'wire: the stored session in the wire form the mandate was signed against.',
    'Ucp\\Sdk\\Provider\\Extension\\StoredCheckout::fromWire($wire)' => 'wire: the stored session in its wire form.',
    'Ucp\\Sdk\\Provider\\Extension\\StoredCheckout::wire()' => 'wire: the stored session in its wire form.',
    'Ucp\\Sdk\\Provider\\IdentityLinkingProviderInterface::providers()' => 'spec-open: schemas/common/identity_linking.json $defs/provider is keyed by its type discriminator and has additionalProperties: true.',
    'Ucp\\Sdk\\Provider\\IdentityLinkingProviderInterface::scopes()' => 'spec-open: schemas/common/identity_linking.json $defs/scope_policy has additionalProperties: true and names only description.',
    'Ucp\\Sdk\\Provider\\TokenizationProviderInterface::detokenize()' => 'spec-open: schemas/common/types/payment_credential.json names only the type discriminator and has additionalProperties: true.',

    // Ucp\Sdk\Service
    'Ucp\\Sdk\\Service\\DiagnosticLoggerInterface::log($context)' => 'external-open: PSR-3 section 1.3 log context, never serialised as UCP JSON.',
    'Ucp\\Sdk\\Service\\NullDiagnosticLogger::log($context)' => 'external-open: PSR-3 section 1.3 log context, never serialised as UCP JSON.',
    'Ucp\\Sdk\\Service\\SigningKeyManagerInterface::publicKeyFromJwk($jwk)' => 'wire: decodes and validates one JWK (RFC 7517).',
];
