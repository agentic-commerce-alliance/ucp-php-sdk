<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Bundle\Bundle;
use Ucp\Sdk\Symfony\UcpSdkBundle;

#[CoversClass(UcpSdkBundle::class)]
final class UcpSdkBundleTest extends TestCase
{
    #[Test]
    public function itIsASymfonyBundleNamedAfterTheSdk(): void
    {
        $bundle = new UcpSdkBundle();

        self::assertInstanceOf(Bundle::class, $bundle);
        self::assertSame('UcpSdkBundle', $bundle->getName());
    }
}
