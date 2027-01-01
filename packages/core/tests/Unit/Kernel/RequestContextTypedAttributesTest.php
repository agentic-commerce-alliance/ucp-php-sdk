<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Kernel;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\ProtocolConfig;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Config\SecurityConfig;
use Ucp\Sdk\Config\TransportConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Profile\PlatformProfile;
use Ucp\Sdk\Domain\Security\SignatureVerificationResult;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Kernel\RequestContext;

#[CoversClass(RequestContext::class)]
final class RequestContextTypedAttributesTest extends TestCase
{
    private RequestContext $context;

    protected function setUp(): void
    {
        $this->context = new RequestContext(Transport::Rest, new HttpRequest('GET', 'https://shop.example/ucp/v1/orders/o1'), new RuntimeConfig(new ProtocolConfig('https://shop.example'), new SecurityConfig(), new TransportConfig([Transport::Rest])), 'req-1');
    }

    #[Test]
    public function thePlatformProfileIsTheOneTheAgentProfileStageStored(): void
    {
        $profile = new PlatformProfile('https://platform.example/profile', '2026-08-25');

        self::assertSame($profile, $this->context->withAttribute(RequestContext::ATTR_PLATFORM_PROFILE, $profile)->platformProfile());
    }

    #[Test]
    public function thereIsNoPlatformProfileBeforeTheStageStoredOne(): void
    {
        self::assertNull($this->context->platformProfile());
        self::assertNull($this->context->withAttribute(RequestContext::ATTR_PLATFORM_PROFILE, 'https://platform.example/profile')->platformProfile());
    }

    #[Test]
    public function theSignatureResultIsTheOneTheVerificationStageStored(): void
    {
        $result = new SignatureVerificationResult(true, 'kid-1');

        self::assertSame($result, $this->context->withAttribute(RequestContext::ATTR_SIGNATURE_RESULT, $result)->signatureResult());
    }

    #[Test]
    public function thereIsNoSignatureResultBeforeTheStageStoredOne(): void
    {
        self::assertNull($this->context->signatureResult());
        self::assertNull($this->context->withAttribute(RequestContext::ATTR_SIGNATURE_RESULT, true)->signatureResult());
    }
}
