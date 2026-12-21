<?php

declare(strict_types=1);

namespace Ucp\Tests\Architecture;

use PHPat\Selector\Selector;
use PHPat\Test\Builder\Rule;
use PHPat\Test\PHPat;

/**
 * The layering of `ucp-php-sdk/symfony-bundle`, checked by phpat inside `composer phpstan`.
 * See CoreArchitectureRules for how the rules are run.
 */
final class BundleArchitectureRules
{
    /**
     * HttpFoundation is the edge where a Symfony request becomes an `HttpRequest` and an
     * `HttpResponse` becomes a Symfony response. Everything behind that edge, core included,
     * works on the SDK's own HTTP objects.
     */
    public function testOnlyTheHttpEdgeTouchesHttpFoundation(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('Ucp\Sdk'))
            ->excluding(
                Selector::inNamespace('Ucp\Sdk\Symfony\Bridge'),
                Selector::inNamespace('Ucp\Sdk\Symfony\Controller'),
                Selector::inNamespace('Ucp\Sdk\Symfony\DependencyInjection'),
                Selector::inNamespace('Ucp\Sdk\Tests'),
                Selector::inNamespace('Ucp\Sdk\Symfony\Tests'),
            )
            ->shouldNotDependOn()
            ->classes(Selector::inNamespace('Symfony\Component\HttpFoundation'))
            ->because('Only Bridge, Controller and DependencyInjection translate between Symfony and SDK HTTP objects.');
    }
}
