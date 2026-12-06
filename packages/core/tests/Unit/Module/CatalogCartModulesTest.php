<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Module;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\ProtocolConfig;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Cart\Cart;
use Ucp\Sdk\Domain\Cart\CartCreateCommand;
use Ucp\Sdk\Domain\Cart\CartReference;
use Ucp\Sdk\Domain\Cart\CartUpdateCommand;
use Ucp\Sdk\Domain\Cart\Discounts;
use Ucp\Sdk\Domain\Catalog\CatalogLookupQuery;
use Ucp\Sdk\Domain\Catalog\CatalogLookupResult;
use Ucp\Sdk\Domain\Catalog\CatalogSearchQuery;
use Ucp\Sdk\Domain\Catalog\CatalogSearchResult;
use Ucp\Sdk\Domain\Catalog\Product;
use Ucp\Sdk\Domain\Catalog\ProductDetail;
use Ucp\Sdk\Domain\Catalog\ProductQuery;
use Ucp\Sdk\Domain\Catalog\ProductVariant;
use Ucp\Sdk\Domain\Common\Description;
use Ucp\Sdk\Domain\Common\Item;
use Ucp\Sdk\Domain\Common\LineItem;
use Ucp\Sdk\Domain\Common\Money;
use Ucp\Sdk\Domain\Common\Total;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Module\CartModule;
use Ucp\Sdk\Module\CatalogModule;
use Ucp\Sdk\Module\DiscountModule;
use Ucp\Sdk\Provider\CartProviderInterface;
use Ucp\Sdk\Provider\CatalogProviderInterface;
use Ucp\Sdk\Provider\DiscountProviderInterface;

#[CoversClass(CatalogModule::class)]
#[CoversClass(CartModule::class)]
#[CoversClass(DiscountModule::class)]
final class CatalogCartModulesTest extends TestCase
{
    private CartProviderInterface&MockObject $carts;

    private DiscountProviderInterface&MockObject $discounts;

    private Cart $cart;

    protected function setUp(): void
    {
        $this->cart = new Cart('c1', [], 'EUR', [new Total('total', 0)]);
        $this->carts = $this->createMock(CartProviderInterface::class);
        $this->discounts = $this->createMock(DiscountProviderInterface::class);
    }

    #[Test]
    public function theOperationConstantsNameExactlyTheOperationsEachModuleDefines(): void
    {
        $names = static fn (CapabilityModuleInterface $module): array => array_map(static fn (OperationDefinition $operation): string => $operation->name, $module->operations());

        self::assertSame(['create_cart', 'get_cart', 'update_cart', 'cancel_cart'], CartModule::OPERATIONS);
        self::assertSame(CartModule::OPERATIONS, $names(new CartModule($this->carts)));
        self::assertSame(['search_catalog', 'lookup_catalog', 'get_product'], CatalogModule::OPERATIONS);
        self::assertSame(CatalogModule::OPERATIONS, $names(new CatalogModule($this->createMock(CatalogProviderInterface::class))));
    }

    #[Test]
    public function theCatalogModuleOffersSearchAndLookupAsPostOperations(): void
    {
        $module = new CatalogModule($this->createMock(CatalogProviderInterface::class));
        $operations = [];

        foreach ($module->operations() as $operation) {
            $operations[$operation->name] = $operation;
        }

        self::assertSame([UcpCapability::CatalogSearch->value, UcpCapability::CatalogLookup->value], $module->capabilities());
        self::assertSame(['search_catalog', 'lookup_catalog', 'get_product'], array_keys($operations));
        self::assertSame(UcpCapability::CatalogSearch->value, $operations['search_catalog']->capability);
        self::assertSame(UcpCapability::CatalogLookup->value, $operations['get_product']->capability);
        self::assertSame('/catalog/product', $operations['get_product']->httpPath);

        foreach ($operations as $operation) {
            self::assertSame('POST', $operation->httpMethod);
            self::assertSame('object', $operation->payloadSchema['type']);
        }
    }

    #[Test]
    public function theCatalogModuleRoutesEachQueryToTheProvider(): void
    {
        $product = new Product('p', 'T', Description::plain('d'), [new ProductVariant('v', 'T', Description::plain('d'), new Money(1, 'EUR'))]);
        $search = new CatalogSearchResult([$product]);
        $lookup = new CatalogLookupResult([$product]);
        $detail = new ProductDetail($product);
        $provider = $this->createMock(CatalogProviderInterface::class);
        $provider->method('search')->willReturn($search);
        $provider->method('lookup')->willReturn($lookup);
        $provider->method('product')->willReturn($detail);
        $module = new CatalogModule($provider);
        $call = new OperationCall('x', []);

        self::assertSame($search, $module->execute($call, new CatalogSearchQuery('mug'), $this->context()));
        self::assertSame($lookup, $module->execute($call, new CatalogLookupQuery(['p']), $this->context()));
        self::assertSame($detail, $module->execute($call, new ProductQuery('p'), $this->context()));
    }

    #[Test]
    public function theCatalogModuleRefusesACommandItDidNotDecode(): void
    {
        $this->expectException(\LogicException::class);

        (new CatalogModule($this->createMock(CatalogProviderInterface::class)))->execute(new OperationCall('search_catalog', []), [], $this->context());
    }

    #[Test]
    public function theCartModuleOffersTheFourSpecOperations(): void
    {
        $module = new CartModule($this->carts);
        $byName = [];

        foreach ($module->operations() as $operation) {
            $byName[$operation->name] = $operation;
        }

        self::assertSame([UcpCapability::Cart->value], $module->capabilities());
        self::assertSame(['create_cart', 'get_cart', 'update_cart', 'cancel_cart'], array_keys($byName));
        self::assertSame(201, $byName['create_cart']->successStatus);
        self::assertSame('/carts/{id}', $byName['get_cart']->httpPath);
        self::assertFalse($byName['get_cart']->hasPayload);
        self::assertSame('PUT', $byName['update_cart']->httpMethod);
        self::assertTrue($byName['update_cart']->idempotent);
        self::assertSame('/carts/{id}/cancel', $byName['cancel_cart']->httpPath);
        self::assertIsArray($byName['update_cart']->payloadSchema['properties']);
        self::assertIsArray($byName['create_cart']->payloadSchema['properties']);
        self::assertArrayHasKey('id', $byName['update_cart']->payloadSchema['properties']);
        self::assertArrayNotHasKey('id', $byName['create_cart']->payloadSchema['properties']);
    }

    #[Test]
    public function theCartModuleRoutesEachOperationToTheProvider(): void
    {
        $this->carts->expects(self::once())->method('create')->willReturn($this->cart);
        $this->carts->expects(self::once())->method('get')->with(self::equalTo(new CartReference('c1')))->willReturn($this->cart);
        $this->carts->expects(self::once())->method('update')->with('c1')->willReturn($this->cart);
        $this->carts->expects(self::once())->method('cancel')->with(self::equalTo(new CartReference('c1')))->willReturn($this->cart);
        $module = new CartModule($this->carts);
        $lines = [new LineItem(null, new Item('sku'), 1)];

        self::assertSame($this->cart, $module->execute(new OperationCall('create_cart', []), new CartCreateCommand($lines), $this->context()));
        self::assertSame($this->cart, $module->execute(new OperationCall('get_cart', [], 'c1'), new \stdClass(), $this->context()));
        self::assertSame($this->cart, $module->execute(new OperationCall('update_cart', [], 'c1'), new CartUpdateCommand(null, $lines), $this->context()));
        self::assertSame($this->cart, $module->execute(new OperationCall('cancel_cart', [], 'c1'), new \stdClass(), $this->context()));
    }

    #[Test]
    public function aMissingCartIdInThePathIsAnInvalidRequest(): void
    {
        try {
            (new CartModule($this->carts))->execute(new OperationCall('get_cart', []), new \stdClass(), $this->context());
            self::fail('Expected a protocol exception.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::InvalidRequest, $exception->errorCode);
        }
    }

    #[Test]
    public function aBlankCartIdInThePathIsAnInvalidRequest(): void
    {
        $this->expectException(UcpProtocolException::class);

        (new CartModule($this->carts))->execute(new OperationCall('get_cart', [], ' '), new \stdClass(), $this->context());
    }

    #[Test]
    public function aBodyIdThatDiffersFromThePathIdNeverReachesTheProvider(): void
    {
        $this->carts->expects(self::never())->method('update');

        try {
            (new CartModule($this->carts))->execute(new OperationCall('update_cart', [], 'c1'), new CartUpdateCommand('c2', self::lines()), $this->context());
            self::fail('Expected a protocol exception.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::InvalidRequest, $exception->errorCode);
        }
    }

    #[Test]
    public function aCommandOfTheWrongTypeIsRefused(): void
    {
        $this->expectException(\LogicException::class);

        (new CartModule($this->carts))->execute(new OperationCall('create_cart', []), new \stdClass(), $this->context());
    }

    #[Test]
    public function anUnknownOperationIsRefused(): void
    {
        $this->expectException(\LogicException::class);

        (new CartModule($this->carts))->execute(new OperationCall('delete_cart', [], 'c1'), new \stdClass(), $this->context());
    }

    #[Test]
    public function discountCodesAreResolvedThroughTheDiscountProvider(): void
    {
        $applied = new Discounts(['SPRING']);
        $this->carts->method('create')->willReturn($this->cart);
        $this->discounts->expects(self::once())->method('apply')->with($this->cart, ['SPRING'])->willReturn($applied);

        $result = (new CartModule($this->carts, $this->discounts))->execute(new OperationCall('create_cart', []), new CartCreateCommand(self::lines(), discountCodes: ['SPRING']), $this->context());

        self::assertSame($applied, $result->discounts);
    }

    #[Test]
    public function discountCodesOnAnUpdateAreResolvedToo(): void
    {
        $applied = new Discounts(['SPRING']);
        $this->carts->method('update')->willReturn($this->cart);
        $this->discounts->method('apply')->willReturn($applied);

        $result = (new CartModule($this->carts, $this->discounts))->execute(new OperationCall('update_cart', [], 'c1'), new CartUpdateCommand('c1', self::lines(), discountCodes: ['SPRING']), $this->context());

        self::assertSame($applied, $result->discounts);
    }

    #[Test]
    public function anEmptyCodeListReachesTheDiscountProviderBecauseItClearsTheCodes(): void
    {
        $cleared = new Discounts();
        $this->carts->method('update')->willReturn($this->cart);
        $this->discounts->expects(self::once())->method('apply')->with($this->cart, [])->willReturn($cleared);

        $result = (new CartModule($this->carts, $this->discounts))->execute(new OperationCall('update_cart', [], 'c1'), new CartUpdateCommand('c1', self::lines(), discountCodes: []), $this->context());

        self::assertSame($cleared, $result->discounts);
    }

    #[Test]
    public function aCartThatAlreadyCarriesDiscountsIsNotResolvedAgain(): void
    {
        // A platform whose codes change its totals applies them in the cart provider.
        $reported = new Discounts(['SPRING']);
        $this->carts->method('update')->willReturn($this->cart->withDiscounts($reported));
        $this->discounts->expects(self::never())->method('apply');

        $result = (new CartModule($this->carts, $this->discounts))->execute(new OperationCall('update_cart', [], 'c1'), new CartUpdateCommand('c1', self::lines(), discountCodes: ['SPRING']), $this->context());

        self::assertSame($reported, $result->discounts);
    }

    #[Test]
    public function noDiscountLookupHappensWithoutCodesOrWithoutAProviderOrWhenTheCapabilityIsOff(): void
    {
        $this->carts->method('create')->willReturn($this->cart);
        $this->discounts->expects(self::never())->method('apply');

        $withoutCodes = (new CartModule($this->carts, $this->discounts))->execute(new OperationCall('create_cart', []), new CartCreateCommand(self::lines()), $this->context());
        $withoutProvider = (new CartModule($this->carts))->execute(new OperationCall('create_cart', []), new CartCreateCommand(self::lines(), discountCodes: ['A']), $this->context());
        $capabilityOff = (new CartModule($this->carts, $this->discounts))->execute(new OperationCall('create_cart', []), new CartCreateCommand(self::lines(), discountCodes: ['A']), $this->context([UcpCapability::Cart->value]));

        self::assertNull($withoutCodes->discounts);
        self::assertNull($withoutProvider->discounts);
        self::assertNull($capabilityOff->discounts);
    }

    #[Test]
    public function theDiscountModuleOnlyAdvertisesTheCapability(): void
    {
        $module = new DiscountModule();

        self::assertSame([UcpCapability::Discount->value], $module->capabilities());
        self::assertSame([], $module->operations());

        $this->expectException(\LogicException::class);

        $module->execute(new OperationCall('anything', []), [], $this->context());
    }

    /**
     * @return list<LineItem>
     */
    private static function lines(): array
    {
        return [new LineItem(null, new Item('sku'), 1)];
    }

    /**
     * @param list<string> $enabledCapabilities
     */
    private function context(array $enabledCapabilities = []): RequestContext
    {
        $config = RuntimeConfig::builder('https://shop.example')->withProtocol(new ProtocolConfig('https://shop.example', enabledCapabilities: $enabledCapabilities))->build();

        return new RequestContext(Transport::Rest, new HttpRequest('POST', 'https://shop.example/ucp/v1/x'), $config, 'req-1', null, null);
    }
}
