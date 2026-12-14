<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel;

use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Capability\BuyerIdentity;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Profile\PlatformProfile;
use Ucp\Sdk\Domain\Security\SignatureVerificationResult;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Protocol\ProtocolPackInterface;

/**
 * What every pipeline stage sees about the request in flight. Immutable: a stage that learns
 * something passes a changed copy to `$next`.
 *
 * `$request` carries the public URI (as resolved behind proxies), which is the one signatures cover.
 * `$attributes` is how stages hand results to later stages and to the response assembler without
 * the context growing a field per stage.
 */
final class RequestContext
{
    public const ATTR_NEGOTIATED_CAPABILITIES = 'ucp.negotiated_capabilities';
    public const ATTR_PAYMENT_HANDLERS = 'ucp.payment_handlers';
    public const ATTR_JSON_RPC_ID = 'ucp.json_rpc_id';
    /** The JSON-RPC `method` of an A2A or MCP request, set by the JSON-RPC envelope stage. */
    public const ATTR_JSON_RPC_METHOD = 'ucp.json_rpc_method';
    /** The calling platform's decoded profile, set by the agent-profile stage. */
    public const ATTR_PLATFORM_PROFILE = 'ucp.platform_profile';
    /** The RFC 9421 verification outcome, set by the signature verification stage. */
    public const ATTR_SIGNATURE_RESULT = 'ucp.signature_result';
    /** An idempotency key a transport carried outside the `Idempotency-Key` header (MCP `meta`). */
    public const ATTR_IDEMPOTENCY_KEY = 'ucp.idempotency_key';
    /** A platform profile URL a transport carried outside the `UCP-Agent` header (MCP `meta`). */
    public const ATTR_AGENT_PROFILE_URI = 'ucp.agent_profile_uri';
    /** The {@see Operation\OperationCall} the request names, set once by the operation resolution stage. */
    public const ATTR_OPERATION_CALL = 'ucp.operation_call';
    /** The verified {@see BuyerIdentity} of a request that carried a user identity token. */
    public const ATTR_BUYER_IDENTITY = 'ucp.buyer_identity';

    /**
     * @param array<string, mixed> $attributes
     */
    public function __construct(
        public readonly Transport $transport,
        public readonly HttpRequest $request,
        public readonly RuntimeConfig $config,
        public readonly string $requestId,
        public readonly ?UcpProtocolVersion $routeVersion = null,
        public readonly ?ProtocolPackInterface $pack = null,
        public readonly ?string $operationName = null,
        public readonly array $attributes = [],
    ) {
    }

    public function withPack(ProtocolPackInterface $pack): self
    {
        return new self($this->transport, $this->request, $this->config, $this->requestId, $this->routeVersion, $pack, $this->operationName, $this->attributes);
    }

    public function withOperationName(?string $operationName): self
    {
        return new self($this->transport, $this->request, $this->config, $this->requestId, $this->routeVersion, $this->pack, $operationName, $this->attributes);
    }

    public function withAttribute(string $name, mixed $value): self
    {
        return new self($this->transport, $this->request, $this->config, $this->requestId, $this->routeVersion, $this->pack, $this->operationName, [...$this->attributes, $name => $value]);
    }

    public function attribute(string $name, mixed $default = null): mixed
    {
        return array_key_exists($name, $this->attributes) ? $this->attributes[$name] : $default;
    }

    /**
     * The buyer of a request whose user identity token the host verified, or `null` when the request
     * is not user-authenticated.
     */
    public function buyerIdentity(): ?BuyerIdentity
    {
        $identity = $this->attributes[self::ATTR_BUYER_IDENTITY] ?? null;

        return $identity instanceof BuyerIdentity ? $identity : null;
    }

    /**
     * The calling platform's decoded profile, or `null` before the agent-profile stage ran. That
     * stage refuses a request whose profile it cannot fetch, so a provider always sees one.
     */
    public function platformProfile(): ?PlatformProfile
    {
        $profile = $this->attributes[self::ATTR_PLATFORM_PROFILE] ?? null;

        return $profile instanceof PlatformProfile ? $profile : null;
    }

    /**
     * The RFC 9421 verification outcome, or `null` when the signature policy is `off` (the stage
     * does not run then) and before the stage ran. A result does not mean a valid signature: under
     * the `log` policy an unsigned or failing request passes on, so check `$verified`.
     */
    public function signatureResult(): ?SignatureVerificationResult
    {
        $result = $this->attributes[self::ATTR_SIGNATURE_RESULT] ?? null;

        return $result instanceof SignatureVerificationResult ? $result : null;
    }

    /**
     * A request header, matched case-insensitively.
     */
    public function header(string $name): ?string
    {
        foreach ($this->request->headers as $key => $value) {
            if (strcasecmp((string) $key, $name) === 0) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @throws \LogicException when called before the protocol-version stage bound a pack
     */
    public function requirePack(): ProtocolPackInterface
    {
        return $this->pack ?? throw new \LogicException('No protocol pack is bound yet; the protocol version stage must run first.');
    }

    public function version(): UcpProtocolVersion
    {
        return $this->pack?->version() ?? $this->routeVersion ?? $this->config->protocol->primaryVersion;
    }
}
