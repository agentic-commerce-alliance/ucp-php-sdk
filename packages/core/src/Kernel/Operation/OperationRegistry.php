<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Operation;

use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * Every operation the installed capability modules offer, indexed for each transport.
 *
 * It also answers which of them a request may use: an operation is served for a version when its
 * module is available in that version ({@see VersionScopedModuleInterface}) and, when the runtime
 * configuration restricts `enabledCapabilities`, its capability is in that list.
 */
final class OperationRegistry
{
    /**
     * @var array<string, OperationDefinition>
     */
    private array $byName = [];

    /**
     * @var array<string, CapabilityModuleInterface>
     */
    private array $modules = [];

    /**
     * @var array<string, string>
     */
    private array $byTool = [];

    /**
     * @var array<string, string>
     */
    private array $byAction = [];

    /**
     * @var array<string, string>
     */
    private array $byRoute = [];

    /**
     * Capability id => the versions it exists in, or null for every version. A capability two
     * modules offer is available wherever either module is.
     *
     * @var array<string, list<UcpProtocolVersion>|null>
     */
    private array $capabilities = [];

    /**
     * Capability id => the first module that publishes a `config` object for it.
     *
     * @var array<string, ConfiguredCapabilityModuleInterface>
     */
    private array $configured = [];

    /**
     * @param iterable<CapabilityModuleInterface> $modules
     */
    public function __construct(iterable $modules)
    {
        foreach ($modules as $module) {
            foreach ($module->capabilities() as $capability) {
                $this->addCapability($module, $capability);
            }

            foreach ($module->operations() as $definition) {
                $this->register($module, $definition);
            }
        }
    }

    public function get(string $name): ?OperationDefinition
    {
        return $this->byName[$name] ?? null;
    }

    public function moduleFor(OperationDefinition $definition): CapabilityModuleInterface
    {
        return $this->modules[$definition->name];
    }

    public function byToolName(string $tool): ?OperationDefinition
    {
        return isset($this->byTool[$tool]) ? $this->byName[$this->byTool[$tool]] : null;
    }

    public function byA2aAction(string $action): ?OperationDefinition
    {
        return isset($this->byAction[$action]) ? $this->byName[$this->byAction[$action]] : null;
    }

    /**
     * Finds the operation for an HTTP method and a path below `/ucp/v1`, binding `{id}` and friends.
     *
     * @return array{definition: OperationDefinition, params: array<string, string>}|null
     */
    public function matchRoute(string $method, string $path): ?array
    {
        $method = strtoupper($method);
        $path = '/' . trim($path, '/');

        foreach ($this->byRoute as $name) {
            $definition = $this->byName[$name];

            if (strtoupper($definition->httpMethod) !== $method) {
                continue;
            }

            $pattern = '#^' . preg_replace('#\\\{([a-z_]+)\\\}#', '(?P<$1>[^/]+)', preg_quote(rtrim($definition->httpPath, '/'), '#')) . '$#';

            if (preg_match($pattern, $path, $matches) === 1) {
                $params = [];

                foreach ($matches as $key => $value) {
                    if (is_string($key)) {
                        $params[$key] = rawurldecode($value);
                    }
                }

                return ['definition' => $definition, 'params' => $params];
            }
        }

        return null;
    }

    /**
     * @return list<OperationDefinition>
     */
    public function definitions(): array
    {
        return array_values($this->byName);
    }

    /**
     * @return list<string>
     */
    public function capabilityIds(): array
    {
        return array_keys($this->capabilities);
    }

    /**
     * Whether a request bound to `$version` may run the operation.
     *
     * @param list<string> $enabledCapabilities the runtime restriction; empty for none
     */
    public function isServed(OperationDefinition $definition, UcpProtocolVersion $version, array $enabledCapabilities = []): bool
    {
        $module = $this->modules[$definition->name] ?? null;

        if ($module === null || ($enabledCapabilities !== [] && ! in_array($definition->capability, $enabledCapabilities, true))) {
            return false;
        }

        return ! $module instanceof VersionScopedModuleInterface || in_array($version, $module->availableIn(), true);
    }

    /**
     * The operations a request bound to `$version` may run, in registration order.
     *
     * @param list<string> $enabledCapabilities the runtime restriction; empty for none
     *
     * @return list<OperationDefinition>
     */
    public function servedDefinitions(UcpProtocolVersion $version, array $enabledCapabilities = []): array
    {
        return array_values(array_filter(
            $this->byName,
            fn (OperationDefinition $definition): bool => $this->isServed($definition, $version, $enabledCapabilities),
        ));
    }

    /**
     * The capability ids a business serves in `$version`, in registration order.
     *
     * @param list<string> $enabledCapabilities the runtime restriction; empty for none
     *
     * @return list<string>
     */
    public function servedCapabilityIds(UcpProtocolVersion $version, array $enabledCapabilities = []): array
    {
        $ids = [];

        foreach ($this->capabilities as $id => $versions) {
            if (($versions === null || in_array($version, $versions, true)) && ($enabledCapabilities === [] || in_array($id, $enabledCapabilities, true))) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * The `config` object the Business declares for a capability, or null when no module publishes one.
     *
     * @return array<string, mixed>|null
     */
    public function capabilityConfig(string $capability, RequestContext $context): ?array
    {
        return isset($this->configured[$capability]) ? $this->configured[$capability]->capabilityConfig($context) : null;
    }

    private function register(CapabilityModuleInterface $module, OperationDefinition $definition): void
    {
        if (isset($this->byName[$definition->name])) {
            throw new \InvalidArgumentException(sprintf('Operation "%s" is registered twice.', $definition->name));
        }

        $this->index($this->byRoute, strtoupper($definition->httpMethod) . ' ' . $definition->httpPath, $definition->name, 'route');
        $this->index($this->byTool, $definition->toolName, $definition->name, 'tool name');

        foreach ($definition->a2aActions as $action) {
            $this->index($this->byAction, $action, $definition->name, 'A2A action');
        }

        $this->byName[$definition->name] = $definition;
        $this->modules[$definition->name] = $module;
        $this->addCapability($module, $definition->capability);
    }

    private function addCapability(CapabilityModuleInterface $module, string $capability): void
    {
        if ($module instanceof ConfiguredCapabilityModuleInterface && ! isset($this->configured[$capability])) {
            $this->configured[$capability] = $module;
        }

        $versions = $module instanceof VersionScopedModuleInterface ? $module->availableIn() : null;

        if (! array_key_exists($capability, $this->capabilities)) {
            $this->capabilities[$capability] = $versions;

            return;
        }

        $known = $this->capabilities[$capability];

        if ($known === null || $versions === null) {
            $this->capabilities[$capability] = null;

            return;
        }

        foreach ($versions as $version) {
            if (! in_array($version, $known, true)) {
                $known[] = $version;
            }
        }

        $this->capabilities[$capability] = $known;
    }

    /**
     * @param array<string, string> $index
     */
    private function index(array &$index, string $key, string $operation, string $what): void
    {
        if (isset($index[$key])) {
            throw new \InvalidArgumentException(sprintf('Operations "%s" and "%s" both claim %s "%s".', $index[$key], $operation, $what, $key));
        }

        $index[$key] = $operation;
    }
}
