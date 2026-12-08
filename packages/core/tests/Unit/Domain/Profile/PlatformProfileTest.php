<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Domain\Profile;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Domain\Profile\PlatformProfile;
use Ucp\Sdk\Domain\Profile\ProfileEntity;

#[CoversClass(PlatformProfile::class)]
final class PlatformProfileTest extends TestCase
{
    #[Test]
    public function theOrderWebhookUrlIsTheOneTheOrderCapabilityConfigPublishes(): void
    {
        $profile = new PlatformProfile('https://platform.example/profile', '2026-08-25', capabilities: [
            'dev.ucp.shopping.checkout' => [new ProfileEntity('dev.ucp.shopping.checkout', '2026-08-25', config: new JsonObject(['webhook_url' => 'https://platform.example/wrong']))],
            'dev.ucp.shopping.order' => [new ProfileEntity('dev.ucp.shopping.order', '2026-08-25', config: new JsonObject(['webhook_url' => 'https://platform.example/webhooks/ucp/orders']))],
        ]);

        self::assertSame('https://platform.example/webhooks/ucp/orders', $profile->orderWebhookUrl());
    }

    #[Test]
    public function anOrderEntryWithoutAUsableWebhookUrlIsSkipped(): void
    {
        $profile = new PlatformProfile('https://platform.example/profile', '2026-08-25', capabilities: [
            'dev.ucp.shopping.order' => [
                new ProfileEntity('dev.ucp.shopping.order', '2026-04-08'),
                new ProfileEntity('dev.ucp.shopping.order', '2026-04-08', config: new JsonObject(['webhook_url' => ' '])),
                new ProfileEntity('dev.ucp.shopping.order', '2026-04-08', config: new JsonObject(['webhook_url' => ['https://platform.example/a']])),
                new ProfileEntity('dev.ucp.shopping.order', '2026-08-25', config: new JsonObject(['webhook_url' => 'https://platform.example/orders'])),
            ],
        ]);

        self::assertSame('https://platform.example/orders', $profile->orderWebhookUrl());
    }

    #[Test]
    public function aPlatformWithoutTheOrderCapabilityHasNoOrderWebhookUrl(): void
    {
        self::assertNull((new PlatformProfile('https://platform.example/profile', '2026-08-25'))->orderWebhookUrl());
    }
}
