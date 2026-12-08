<?php

declare(strict_types=1);

namespace Ucp\Tests\Architecture;

use PHPat\Selector\Selector;
use PHPat\Selector\SelectorInterface;
use PHPat\Test\Builder\Rule;
use PHPat\Test\PHPat;

/**
 * The v1 layering of `ucp-php-sdk/core`, checked by phpat inside `composer phpstan`.
 *
 * phpat runs every public `test*` method of a service tagged `phpat.test` in phpstan.neon.dist.
 * PHP's own classes are allowed everywhere (`phpat.ignore_built_in_classes`), so "depends on
 * nothing" below means "on nothing outside PHP". Every exception is named class by class and
 * recorded in docs/v1-decisions-log.md (H14); widen one only together with that entry.
 */
final class CoreArchitectureRules
{
    /** The namespaces in the public API snapshot (AGENTS.md, "Stable And Internal Areas"). */
    private const STABLE_NAMESPACES = [
        'Ucp\Sdk\Config',
        'Ucp\Sdk\Domain',
        'Ucp\Sdk\Enum',
        'Ucp\Sdk\Error',
        'Ucp\Sdk\Event',
        'Ucp\Sdk\Provider',
        'Ucp\Sdk\Repository',
        'Ucp\Sdk\Service',
    ];

    private const PROTOCOL_VERSION_DIRECTORY = __DIR__ . '/../../packages/core/src/Protocol/Version';

    /**
     * Core installs into any dependency graph because it requires nothing but PHP and the
     * extensions it calls (`CoreComposerDependencySurfaceTest`). This is the code side of that
     * promise: not even the bundle, which lives under the same root namespace.
     */
    public function testCoreDependsOnlyOnItself(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('Ucp\Sdk'))
            ->excluding(...self::notCore())
            ->canOnlyDependOn()
            ->classes(Selector::inNamespace('Ucp\Sdk'))
            ->excluding(...self::notCore())
            ->because('ucp-php-sdk/core requires nothing but PHP and its extensions.');
    }

    public function testEnumDependsOnlyOnEnum(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('Ucp\Sdk\Enum'))
            ->canOnlyDependOn()
            ->classes(Selector::inNamespace('Ucp\Sdk\Enum'))
            ->because('Enums are the leaves of the stable surface.');
    }

    public function testEventDependsOnlyOnEnum(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('Ucp\Sdk\Event'))
            ->canOnlyDependOn()
            ->classes(Selector::inNamespace('Ucp\Sdk\Enum'))
            ->because('Events are observed by adopters and must carry nothing they cannot construct.');
    }

    public function testStableSurfaceDoesNotDependOnPipelineOrModules(): Rule
    {
        return PHPat::rule()
            ->classes(...self::stable())
            ->shouldNotDependOn()
            ->classes(
                Selector::inNamespace('Ucp\Sdk\Kernel\Pipeline'),
                Selector::inNamespace('Ucp\Sdk\Module'),
            )
            ->because('The stable surface is what adopters code against; the pipeline and modules are wiring behind it.');
    }

    /**
     * Stable code may reach an `Internal` helper only where H14 decided it may: the config groups
     * validate through `ConfigAssert`, and the error renderers encode through `Json` and
     * `ErrorMessages`. The two cases are the next two rules.
     */
    public function testStableSurfaceDoesNotDependOnInternal(): Rule
    {
        return PHPat::rule()
            ->classes(...self::stable())
            ->excluding(
                Selector::inNamespace('Ucp\Sdk\Config'),
                Selector::inNamespace('Ucp\Sdk\Error'),
            )
            ->shouldNotDependOn()
            ->classes(Selector::inNamespace('Ucp\Sdk\Internal'))
            ->because('Internal classes may change in any release; stable code must not expose them.');
    }

    public function testConfigUsesOnlyConfigAssertFromInternal(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('Ucp\Sdk\Config'))
            ->shouldNotDependOn()
            ->classes(Selector::inNamespace('Ucp\Sdk\Internal'))
            ->excluding(Selector::classname('Ucp\Sdk\Internal\Config\ConfigAssert'))
            ->because('H14 allows the config groups ConfigAssert, and nothing else from Internal.');
    }

    /**
     * `Error` is a leaf apart from its two renderers, which turn a `ProtocolError` into an
     * `HttpResponse` and are the only `Error` classes allowed into `Domain` or `Internal`. Together
     * with the `Domain` rule below, this pins the `Domain` <-> `Error` cycle to its two known edges.
     */
    public function testErrorStaysALeafOutsideItsRenderers(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('Ucp\Sdk\Error'))
            ->excluding(
                self::errorRenderers(),
                Selector::classname('Ucp\Sdk\Error\BusinessOutcomeException'),
                Selector::classname('Ucp\Sdk\Error\ProtocolError'),
            )
            ->shouldNotDependOn()
            ->classes(
                Selector::inNamespace('Ucp\Sdk\Domain'),
                Selector::inNamespace('Ucp\Sdk\Internal'),
            )
            ->because('Only the error renderers may reach Domain or Internal, and BusinessOutcomeException and ProtocolError carry Domain\Common\Message (AR8).');
    }

    public function testErrorRenderersUseOnlyTheirKnownHelpers(): Rule
    {
        return PHPat::rule()
            ->classes(self::errorRenderers())
            ->shouldNotDependOn()
            ->classes(
                Selector::inNamespace('Ucp\Sdk\Domain'),
                Selector::inNamespace('Ucp\Sdk\Internal'),
            )
            ->excluding(
                Selector::classname('Ucp\Sdk\Domain\Http\HttpResponse'),
                Selector::classname('Ucp\Sdk\Internal\Json'),
                Selector::classname('Ucp\Sdk\Internal\ErrorMessages'),
            )
            ->because('H14 allows the error renderers HttpResponse, Json and ErrorMessages, and nothing else.');
    }

    public function testDomainUsesOnlyMessageSeverityFromError(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('Ucp\Sdk\Domain'))
            ->shouldNotDependOn()
            ->classes(Selector::inNamespace('Ucp\Sdk\Error'))
            ->excluding(Selector::classname('Ucp\Sdk\Error\MessageSeverity'))
            ->because('H14 allows Domain\Common\Message the MessageSeverity enum, and nothing else from Error.');
    }

    /**
     * One rule per protocol pack, found on disk, so a pack added later is covered without editing
     * this file. `Version\Shared` and `Version\Checkout` hold codecs the packs share and are not
     * packs themselves.
     *
     * @return iterable<string, Rule>
     */
    public function testProtocolPacksDoNotDependOnEachOther(): iterable
    {
        $packs = array_map('basename', glob(self::PROTOCOL_VERSION_DIRECTORY . '/V[0-9]*', GLOB_ONLYDIR) ?: []);

        if (count($packs) < 2) {
            throw new \LogicException(sprintf('Expected at least two protocol packs under %s, found %d.', self::PROTOCOL_VERSION_DIRECTORY, count($packs)));
        }

        foreach ($packs as $pack) {
            $others = array_values(array_filter($packs, static fn (string $other): bool => $other !== $pack));

            yield $pack => PHPat::rule()
                ->classes(Selector::inNamespace('Ucp\Sdk\Protocol\Version\\' . $pack))
                ->shouldNotDependOn()
                ->classes(...array_map(
                    static fn (string $other): SelectorInterface => Selector::inNamespace('Ucp\Sdk\Protocol\Version\\' . $other),
                    $others,
                ))
                ->because('Each UCP version is served by its own pack; shared code belongs in Version\Shared.');
        }
    }

    /** @return list<SelectorInterface> */
    private static function stable(): array
    {
        return array_map(
            static fn (string $namespace): SelectorInterface => Selector::inNamespace($namespace),
            self::STABLE_NAMESPACES,
        );
    }

    /** @return list<SelectorInterface> */
    private static function notCore(): array
    {
        return [
            Selector::inNamespace('Ucp\Sdk\Symfony'),
            Selector::inNamespace('Ucp\Sdk\Tests'),
        ];
    }

    private static function errorRenderers(): SelectorInterface
    {
        return Selector::classname('/^Ucp\\\\Sdk\\\\Error\\\\[A-Za-z0-9_]+ErrorRenderer$/', true);
    }
}
