<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Unit\DependencyInjection;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Ucp\Sdk\Module\CatalogModule;
use Ucp\Sdk\Provider\CatalogProviderInterface;
use Ucp\Sdk\Symfony\DependencyInjection\RegisterCapabilityModulesPass;

/**
 * A host container can hold definitions whose class extends something that is not installed, such
 * as FrameworkBundle's translation extractor visitors when nikic/php-parser is a dev dependency only.
 * Symfony never instantiates them, so the provider scan must not load them either: autoloading such a
 * class is a fatal error, not an exception.
 */
#[CoversClass(RegisterCapabilityModulesPass::class)]
final class RegisterCapabilityModulesPassMissingParentTest extends TestCase
{
    private const BROKEN_CLASS = __NAMESPACE__ . '\\ServiceImplementingAMissingInterface';

    private string $fixtureFile;

    /** @var \Closure(string): void */
    private \Closure $autoloader;

    protected function setUp(): void
    {
        // Generated at run time so no class in the repository refers to a missing interface.
        $this->fixtureFile = tempnam(sys_get_temp_dir(), 'ucp-missing-parent-') ?: throw new \RuntimeException('tempnam failed');
        file_put_contents($this->fixtureFile, sprintf(
            '<?php namespace %s; final class ServiceImplementingAMissingInterface implements \Ucp\Sdk\Symfony\Tests\NotInstalled\MissingInterface {}',
            __NAMESPACE__,
        ));

        $this->autoloader = function (string $class): void {
            if ($class === self::BROKEN_CLASS) {
                require $this->fixtureFile;
            }
        };
        spl_autoload_register($this->autoloader);
    }

    protected function tearDown(): void
    {
        spl_autoload_unregister($this->autoloader);
        unlink($this->fixtureFile);
    }

    #[Test]
    public function aServiceWhoseParentIsMissingIsSkippedAndARealProviderIsStillFound(): void
    {
        $container = new ContainerBuilder();
        $container->register('host.unloadable', self::BROKEN_CLASS);
        $container->register('host.catalog', $this->createMock(CatalogProviderInterface::class)::class);

        (new RegisterCapabilityModulesPass())->process($container);

        self::assertSame('host.catalog', (string) $container->getAlias(CatalogProviderInterface::class));
        self::assertTrue($container->hasDefinition(CatalogModule::class));
    }
}
