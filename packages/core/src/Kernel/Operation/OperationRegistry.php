<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Operation;

/**
 * Every operation the installed capability modules offer, indexed for each transport.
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
     * @var array<string, true>
     */
    private array $capabilities = [];

    /**
     * @param iterable<CapabilityModuleInterface> $modules
     */
    public function __construct(iterable $modules)
    {
        foreach ($modules as $module) {
            foreach ($module->capabilities() as $capability) {
                $this->capabilities[$capability] = true;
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
        $this->capabilities[$definition->capability] = true;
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
