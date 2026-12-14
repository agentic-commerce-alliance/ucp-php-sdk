<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Unit\Bridge;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Symfony\Bridge\EmbeddedHostParameters;
use Ucp\Sdk\Symfony\Bridge\EmbeddedPage;

#[CoversClass(EmbeddedPage::class)]
#[CoversClass(EmbeddedHostParameters::class)]
final class EmbeddedPageTest extends TestCase
{
    private RequestContext $context;

    protected function setUp(): void
    {
        $this->context = new RequestContext(
            Transport::Embedded,
            new HttpRequest('GET', 'https://shop.example/ucp/embedded/checkout/c1'),
            RuntimeConfig::builder('https://shop.example')->build(),
            'request-1',
        );
    }

    #[Test]
    public function aCheckoutPageReadsTheEcParameters(): void
    {
        $page = $this->page('checkout', [
            'ec_version' => '2026-08-25',
            'ec_auth' => 'token-1',
            'ec_delegate' => 'payment.credential',
            'ec_color_scheme' => 'dark',
        ]);

        $parameters = $page->hostParameters();

        self::assertSame('2026-08-25', $parameters->version);
        self::assertSame('token-1', $parameters->auth);
        self::assertSame(['payment.credential'], $parameters->delegate);
        self::assertSame('dark', $parameters->colorScheme);
    }

    #[Test]
    public function aCartPageReadsTheEpParametersAndTheCartDelegateName(): void
    {
        $page = $this->page('cart', [
            'ep_version' => '2026-08-25',
            'ep_auth' => 'token-2',
            'ep_cart_delegate' => 'window.open',
            'ep_color_scheme' => 'light',
        ]);

        $parameters = $page->hostParameters();

        self::assertSame('2026-08-25', $parameters->version);
        self::assertSame('token-2', $parameters->auth);
        self::assertSame(['window.open'], $parameters->delegate);
        self::assertSame('light', $parameters->colorScheme);
    }

    #[Test]
    public function aCartPageIgnoresTheCheckoutParameterNames(): void
    {
        $page = $this->page('cart', [
            'ec_version' => '2026-08-25',
            'ec_auth' => 'token-1',
            'ep_delegate' => 'window.open',
            'ec_delegate' => 'window.open',
            'ec_color_scheme' => 'dark',
        ]);

        self::assertEquals(new EmbeddedHostParameters(), $page->hostParameters());
    }

    #[Test]
    public function aCheckoutPageIgnoresTheCartParameterNames(): void
    {
        $page = $this->page('checkout', [
            'ep_version' => '2026-08-25',
            'ep_auth' => 'token-2',
            'ep_cart_delegate' => 'window.open',
            'ep_color_scheme' => 'dark',
        ]);

        self::assertEquals(new EmbeddedHostParameters(), $page->hostParameters());
    }

    #[Test]
    public function aMissingParameterIsNullOrEmpty(): void
    {
        $parameters = $this->page('checkout', [])->hostParameters();

        self::assertNull($parameters->version);
        self::assertNull($parameters->auth);
        self::assertSame([], $parameters->delegate);
        self::assertNull($parameters->colorScheme);
    }

    #[Test]
    public function anEmptyVersionOrAuthIsNull(): void
    {
        $parameters = $this->page('checkout', ['ec_version' => '', 'ec_auth' => ''])->hostParameters();

        self::assertNull($parameters->version);
        self::assertNull($parameters->auth);
    }

    #[Test]
    public function delegatesAreSplitOnCommasTrimmedAndDeduplicated(): void
    {
        $page = $this->page('checkout', [
            'ec_delegate' => 'payment.instruments_change, payment.credential,,window.open ,payment.credential',
        ]);

        self::assertSame(
            ['payment.instruments_change', 'payment.credential', 'window.open'],
            $page->hostParameters()->delegate,
        );
    }

    #[Test]
    public function aColorSchemeOtherThanLightOrDarkIsIgnored(): void
    {
        $page = $this->page('checkout', ['ec_color_scheme' => 'sepia']);

        self::assertNull($page->hostParameters()->colorScheme);
    }

    #[Test]
    public function theColorSchemeIsCaseSensitive(): void
    {
        $page = $this->page('checkout', ['ec_color_scheme' => 'Dark']);

        self::assertNull($page->hostParameters()->colorScheme);
    }

    #[Test]
    public function anArrayValuedParameterIsIgnored(): void
    {
        $page = $this->page('checkout', ['ec_version' => ['2026-08-25'], 'ec_delegate' => ['window.open']]);

        self::assertEquals(new EmbeddedHostParameters(), $page->hostParameters());
    }

    #[Test]
    public function aPaymentActionPageHasNoHostParameters(): void
    {
        $page = $this->page('payment-action', [
            'ec_version' => '2026-08-25',
            'ep_version' => '2026-08-25',
            'ec_auth' => 'token-1',
        ]);

        self::assertEquals(new EmbeddedHostParameters(), $page->hostParameters());
    }

    /**
     * @param array<string, mixed> $query
     */
    private function page(string $type, array $query): EmbeddedPage
    {
        return new EmbeddedPage(
            $type,
            'resource-1',
            new Request($query),
            $this->context,
            null,
            static fn () => throw new \LogicException('The operation must not run.'),
        );
    }
}
