# Extension Contract

## Stable namespaces

The public API snapshot (`tools/build-public-api-snapshot.php`) covers these core namespaces:

- `Ucp\Sdk\Config`
- `Ucp\Sdk\Domain`
- `Ucp\Sdk\Enum`
- `Ucp\Sdk\Error`
- `Ucp\Sdk\Event`
- `Ucp\Sdk\Provider`
- `Ucp\Sdk\Repository`
- `Ucp\Sdk\Service`

Further entry points adopters use directly:

- public bundle entrypoints in `Ucp\Sdk\Symfony`
- `Ucp\Sdk\Kernel\Operation\UcpOperationBus` and `OperationCall`
- `Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface` for fully custom capabilities
- `Ucp\Sdk\Symfony\Storage\SchemaBootstrapper`

## Replaceable services

Host applications and platform plugins are expected to replace or decorate
services behind these interfaces:

- `ProfileBuilderInterface`
- `RuntimeConfigResolverInterface`
- `PublicRequestUriResolverInterface`
- `CapabilityNegotiatorInterface`
- `SchemaValidatorInterface`
- `AgentProfileFetcherInterface`
- `OrderWebhookPublisherInterface`
- repository interfaces in `Ucp\Sdk\Repository`

## Internal namespaces

The following namespaces are internal and may change in minor releases:

- `Ucp\Sdk\Internal`
- any class marked `@internal`, including parts of `Ucp\Sdk\Security`,
  `Ucp\Sdk\Symfony\Bridge`, and `Ucp\Sdk\Symfony\Storage`

`@internal` is load-bearing rather than advisory here: the backward-compatibility
check skips symbols marked with it, so a signature change to an internal class is
invisible to that gate. Removing the annotation is therefore the act of promotion,
and adding one to something adopters already use silently removes its protection.

## Running an operation from your own transport

`UcpOperationBus` is how a transport this bundle does not ship reaches the
capability layer with the same guarantees the REST routes get -- request and
response schema validation, payload decoding and encoding, and the response
envelope:

```php
$context = new RequestContext(Transport::Mcp, $httpRequest, $runtimeConfig, $requestId, $version, $protocolPack);
$result = $bus->execute(new OperationCall('get_cart', resourceId: $cartId), $context);
```

`$resourceId` exists for operations whose resource identifier arrives from the
transport rather than the payload, so callers do not have to duplicate it into
`$payload`. Signature verification, negotiation, and idempotency are kernel
pipeline stages, not part of the bus; a custom transport that bypasses
`UcpKernel` must provide them itself. A transport that runs through `UcpKernel` gets them
without further work; see
[ReferenceMcpController](../examples/merchant-symfony-app/src/Controller/ReferenceMcpController.php)
for MCP.

## Bootstrapping storage

`SchemaBootstrapper::ensureSchema()`, also exposed as `bin/console ucp:storage:bootstrap`, creates or updates the tables the Doctrine DBAL
storage adapters need. Adopters call it from wherever their platform installs things,
which is typically outside the request lifecycle -- before the container that would
otherwise provide it exists. It is idempotent and additive, and must stay that way,
because it runs again on every upgrade against storage that already holds data.

## Extension hooks

Stable extension hooks are available through:

- provider services implementing `Ucp\Sdk\Provider\*ProviderInterface`, which wire their capability modules automatically
- capability modules (`ucp_sdk.capability_module`)
- checkout extensions (`ucp_sdk.checkout_extension`)
- response sealers (`ucp_sdk.response_sealer`)
- pipeline stages (`ucp_sdk.pipeline_stage`)
- transport bindings (`ucp_sdk.transport_binding`)
- payment handlers (`ucp_sdk.payment_handler`)
- payment mandate verifiers (`Provider\Extension\PaymentMandateVerifierInterface`)
- order webhook enrichers (`ucp_sdk.webhook_enricher`)
- embedded page renderers (`ucp_sdk.embedded_renderer`)
- domain events in `Ucp\Sdk\Event`

The bundle autoconfigures each tag from its interface.

## Platform Provider Boundary

The recommended commerce-platform integration path is:

1. implement the provider interfaces in `Ucp\Sdk\Provider`
2. return public `Ucp\Sdk\Domain` objects rather than platform entities
3. implement `CapabilityModuleInterface` directly only for a capability no provider covers

The shared SDK should not carry Shopware, Sylius, or other platform entity classes in its public surface.
