<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Protocol;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Catalog\CatalogLookupQuery;
use Ucp\Sdk\Domain\Catalog\CatalogSearchQuery;
use Ucp\Sdk\Domain\Catalog\ProductQuery;
use Ucp\Sdk\Domain\Common\ActionInstance;
use Ucp\Sdk\Domain\Common\Actions;
use Ucp\Sdk\Domain\Common\Attribution;
use Ucp\Sdk\Domain\Common\Buyer;
use Ucp\Sdk\Domain\Common\Context;
use Ucp\Sdk\Domain\Common\Description;
use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Domain\Common\PaymentContext;
use Ucp\Sdk\Domain\Common\Policy;
use Ucp\Sdk\Domain\Common\Signals;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Protocol\Version\Shared\AbstractCartCodec;
use Ucp\Sdk\Protocol\Version\Shared\AbstractCatalogCodec;
use Ucp\Sdk\Protocol\Version\Shared\AbstractCommonCodec;
use Ucp\Sdk\Protocol\Version\Shared\WireInput;
use Ucp\Sdk\Protocol\Version\V20260408\CartCodec as CartCodec0408;
use Ucp\Sdk\Protocol\Version\V20260408\CatalogCodec as CatalogCodec0408;
use Ucp\Sdk\Protocol\Version\V20260408\CommonCodec as CommonCodec0408;
use Ucp\Sdk\Protocol\Version\V20260825\CartCodec as CartCodec0825;
use Ucp\Sdk\Protocol\Version\V20260825\CatalogCodec as CatalogCodec0825;
use Ucp\Sdk\Protocol\Version\V20260825\CommonCodec as CommonCodec0825;

/**
 * Decodes spec-shaped request bodies into the canonical commands, and covers what the decoders
 * refuse. The fixtures are written from the request schemas in the pinned tree, not produced by
 * our own encoder.
 */
#[CoversClass(AbstractCartCodec::class)]
#[CoversClass(AbstractCatalogCodec::class)]
#[CoversClass(AbstractCommonCodec::class)]
#[CoversClass(WireInput::class)]
#[CoversClass(CartCodec0825::class)]
#[CoversClass(CatalogCodec0825::class)]
#[CoversClass(CommonCodec0825::class)]
#[CoversClass(CartCodec0408::class)]
#[CoversClass(CatalogCodec0408::class)]
#[CoversClass(CommonCodec0408::class)]
final class CatalogCartDecodeTest extends TestCase
{
    private const CONTEXT = ['address_country' => 'DE', 'address_region' => 'BE', 'postal_code' => '10115', 'location' => 'Berlin', 'intent' => 'gift', 'language' => 'de', 'currency' => 'EUR', 'eligibility' => ['com.example.member'], 'payment' => [['handler' => 'com.example.pay', 'types' => ['card']]], 'x-extra' => 1];

    #[Test]
    public function aSearchRequestOfTheCurrentVersionKeepsEveryMember(): void
    {
        $query = (new CatalogCodec0825())->decode($this->operation('search_catalog'), [
            'query' => 'mug',
            'context' => self::CONTEXT,
            'signals' => ['dev.ucp.buyer_ip' => '203.0.113.7'],
            'attribution' => ['utm_source' => 'newsletter'],
            'filters' => ['categories' => ['Mugs'], 'price' => ['min' => 100, 'max' => 900], 'x-flag' => true],
            'pagination' => ['cursor' => 'abc', 'limit' => 10],
        ]);

        self::assertInstanceOf(CatalogSearchQuery::class, $query);
        self::assertSame('mug', $query->query);
        self::assertNotNull($query->context);
        self::assertNotNull($query->filters);
        self::assertSame('Berlin', $query->context->location);
        self::assertSame(['com.example.member'], $query->context->eligibility);
        self::assertSame('card', $query->context->payment[0]->types[0]);
        self::assertSame(['x-extra' => 1], $query->context->extensions);
        self::assertSame('203.0.113.7', $query->signals?->buyerIp());
        self::assertSame(['utm_source' => 'newsletter'], $query->attribution?->values);
        self::assertSame(['Mugs'], $query->filters->categories);
        self::assertSame(900, $query->filters->price?->max);
        self::assertSame(['x-flag' => true], $query->filters->extensions);
        self::assertSame('abc', $query->pagination?->cursor);
        self::assertSame(10, $query->pagination->limit);
    }

    #[Test]
    public function aConditionFilterIsReadAsLabels(): void
    {
        $query = (new CatalogCodec0825())->decode($this->operation('search_catalog'), ['filters' => ['condition' => ['new', 'refurbished'], 'x-flag' => true]]);

        self::assertInstanceOf(CatalogSearchQuery::class, $query);
        self::assertSame(['new', 'refurbished'], $query->filters?->condition);
        self::assertSame(['x-flag' => true], $query->filters->extensions);
    }

    #[Test]
    #[DataProvider('otherConditionFilters')]
    public function aConditionFilterOfAnotherShapeStaysAnExtension(mixed $condition): void
    {
        $query = (new CatalogCodec0825())->decode($this->operation('search_catalog'), ['filters' => ['condition' => $condition]]);

        self::assertInstanceOf(CatalogSearchQuery::class, $query);
        self::assertSame([], $query->filters?->condition);
        self::assertSame(['condition' => $condition], $query->filters->extensions);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function otherConditionFilters(): iterable
    {
        yield 'a string' => ['new'];
        yield 'an object' => [['grade' => 'new']];
        yield 'a list with a number' => [['new', 1]];
        yield 'a list with an empty label' => [['new', '']];
    }

    #[Test]
    public function aSearchRequestOfTheOlderVersionDoesNotReadTheLocationItDoesNotDeclare(): void
    {
        $query = (new CatalogCodec0408())->decode($this->operation('search_catalog'), ['context' => self::CONTEXT]);

        self::assertInstanceOf(CatalogSearchQuery::class, $query);
        self::assertNull($query->context?->location);
        self::assertSame(['location' => 'Berlin', 'x-extra' => 1], $query->context?->extensions);
    }

    #[Test]
    public function aSearchRequestMayBeEmpty(): void
    {
        $query = (new CatalogCodec0825())->decode($this->operation('search_catalog'), []);

        self::assertInstanceOf(CatalogSearchQuery::class, $query);
        self::assertNull($query->query);
        self::assertNull($query->filters);
        self::assertNull($query->pagination);
    }

    #[Test]
    public function aLookupRequestCarriesItsIdsAndFilters(): void
    {
        $query = (new CatalogCodec0825())->decode($this->operation('lookup_catalog'), ['ids' => ['p1', 'v2'], 'filters' => ['categories' => ['Mugs']]]);

        self::assertInstanceOf(CatalogLookupQuery::class, $query);
        self::assertSame(['p1', 'v2'], $query->ids);
        self::assertSame(['Mugs'], $query->filters?->categories);
    }

    #[Test]
    public function aGetProductRequestCarriesTheSelectionAndPreferences(): void
    {
        $query = (new CatalogCodec0825())->decode($this->operation('get_product'), [
            'id' => 'p1',
            'selected' => [['name' => 'Size', 'label' => 'S', 'id' => 's'], ['name' => 'Color', 'label' => 'Red']],
            'preferences' => ['Size', 'Color'],
        ]);

        self::assertInstanceOf(ProductQuery::class, $query);
        self::assertSame('p1', $query->id);
        self::assertSame('s', $query->selected[0]->id);
        self::assertNull($query->selected[1]->id);
        self::assertSame(['Size', 'Color'], $query->preferences);
    }

    #[Test]
    public function theCatalogCodecRefusesAnOperationItDoesNotOwn(): void
    {
        $this->expectException(\LogicException::class);

        (new CatalogCodec0825())->decode($this->operation('create_cart'), []);
    }

    #[Test]
    public function theCatalogCodecCannotEncodeAForeignResult(): void
    {
        $this->expectException(\LogicException::class);

        (new CatalogCodec0825())->encode($this->operation('search_catalog'), new \stdClass());
    }

    #[Test]
    public function theCartCodecCannotEncodeAForeignResult(): void
    {
        $this->expectException(\LogicException::class);

        (new CartCodec0825())->encode($this->operation('get_cart'), new \stdClass());
    }

    #[Test]
    public function theCodecsAnswerOnlyForTheirOwnOperations(): void
    {
        self::assertTrue((new CatalogCodec0408())->supports($this->operation('get_product')));
        self::assertFalse((new CatalogCodec0408())->supports($this->operation('get_cart')));
        self::assertTrue((new CartCodec0408())->supports($this->operation('cancel_cart')));
        self::assertFalse((new CartCodec0408())->supports($this->operation('search_catalog')));
    }

    #[Test]
    public function aCreateRequestOfTheCurrentVersionKeepsTheQuantityUnitAndDiscountCodes(): void
    {
        $command = (new CartCodec0825())->decode($this->operation('create_cart'), [
            'line_items' => [['id' => 'li', 'item' => ['id' => 'sku', 'quantity_unit' => ['unit' => 'kg', 'display_text' => 'kilogram', 'scale' => 3, 'increment' => 5]], 'quantity' => 2, 'parent_id' => 'p']],
            'discounts' => ['codes' => ['SPRING']],
        ]);

        self::assertInstanceOf(\Ucp\Sdk\Domain\Cart\CartCreateCommand::class, $command);
        self::assertSame('li', $command->lineItems[0]->id);
        self::assertSame('p', $command->lineItems[0]->parentId);
        self::assertSame('kg', $command->lineItems[0]->item->quantityUnit?->unit->code);
        self::assertSame(3, $command->lineItems[0]->item->quantityUnit->unit->scale);
        self::assertSame(5, $command->lineItems[0]->item->quantityUnit->increment);
        self::assertSame(['SPRING'], $command->discountCodes);
    }

    #[Test]
    public function anUpdateWithoutDiscountsCarriesNoCodesSoTheCartKeepsItsOwn(): void
    {
        $command = (new CartCodec0825())->decode($this->operation('update_cart'), [
            'line_items' => [['item' => ['id' => 'sku'], 'quantity' => 1]],
        ]);

        self::assertInstanceOf(\Ucp\Sdk\Domain\Cart\CartUpdateCommand::class, $command);
        self::assertNull($command->discountCodes);
    }

    #[Test]
    public function discountsWithoutCodesCarryNoCodesEither(): void
    {
        $command = (new CartCodec0825())->decode($this->operation('update_cart'), [
            'line_items' => [['item' => ['id' => 'sku'], 'quantity' => 1]],
            'discounts' => [],
        ]);

        self::assertInstanceOf(\Ucp\Sdk\Domain\Cart\CartUpdateCommand::class, $command);
        self::assertNull($command->discountCodes);
    }

    #[Test]
    public function anEmptyCodeListIsKeptBecauseItClearsTheCodes(): void
    {
        $command = (new CartCodec0408())->decode($this->operation('update_cart'), [
            'line_items' => [['item' => ['id' => 'sku'], 'quantity' => 1]],
            'discounts' => ['codes' => []],
        ]);

        self::assertInstanceOf(\Ucp\Sdk\Domain\Cart\CartUpdateCommand::class, $command);
        self::assertSame([], $command->discountCodes);
    }

    #[Test]
    public function aCreateRequestOfTheOlderVersionIgnoresTheQuantityUnit(): void
    {
        $command = (new CartCodec0408())->decode($this->operation('create_cart'), [
            'line_items' => [['item' => ['id' => 'sku', 'quantity_unit' => ['unit' => 'kg', 'display_text' => 'kilogram']], 'quantity' => 1]],
        ]);

        self::assertInstanceOf(\Ucp\Sdk\Domain\Cart\CartCreateCommand::class, $command);
        self::assertNull($command->lineItems[0]->item->quantityUnit);
    }

    #[Test]
    public function aQuantityUnitWithoutAnIncrementDefaultsToOne(): void
    {
        $command = (new CartCodec0825())->decode($this->operation('create_cart'), [
            'line_items' => [['item' => ['id' => 'sku', 'quantity_unit' => ['unit' => 'kg', 'display_text' => 'kilogram']], 'quantity' => 1]],
        ]);

        self::assertInstanceOf(\Ucp\Sdk\Domain\Cart\CartCreateCommand::class, $command);
        self::assertSame(1, $command->lineItems[0]->item->quantityUnit?->increment);
    }

    #[Test]
    public function anUpdateRequestKeepsBuyerAndBodyId(): void
    {
        $command = (new CartCodec0408())->decode($this->operation('update_cart'), [
            'id' => 'c1',
            'line_items' => [['item' => ['id' => 'sku'], 'quantity' => 1]],
            'buyer' => ['first_name' => 'Jane', 'last_name' => 'Doe', 'email' => 'j@x.example', 'phone_number' => '+49', 'x-note' => 'vip'],
        ]);

        self::assertInstanceOf(\Ucp\Sdk\Domain\Cart\CartUpdateCommand::class, $command);
        self::assertSame('c1', $command->bodyId);
        self::assertSame('Doe', $command->buyer?->lastName);
        self::assertSame('+49', $command->buyer->phoneNumber);
        self::assertSame(['x-note' => 'vip'], $command->buyer->extensions);
    }

    #[Test]
    public function aBodylessOperationDecodesToAnEmptyCommand(): void
    {
        self::assertEquals(new \stdClass(), (new CartCodec0825())->decode($this->operation('get_cart'), []));
    }

    /**
     * @return iterable<string, array{string, array<array-key, mixed>, string}>
     */
    public static function invalidRequests(): iterable
    {
        yield 'line items missing' => ['create_cart', [], '/line_items'];
        yield 'line items empty on create' => ['create_cart', ['line_items' => []], '/line_items'];
        yield 'line items empty on update' => ['update_cart', ['line_items' => []], '/line_items'];
        yield 'line items not a list' => ['create_cart', ['line_items' => ['a' => 1]], '/line_items'];
        yield 'line item not an object' => ['create_cart', ['line_items' => ['x']], '/line_items/0'];
        yield 'item missing' => ['create_cart', ['line_items' => [['quantity' => 1]]], '/line_items/0/item'];
        yield 'item id not a string' => ['create_cart', ['line_items' => [['item' => ['id' => 5], 'quantity' => 1]]], '/line_items/0/item/id'];
        yield 'quantity not an integer' => ['create_cart', ['line_items' => [['item' => ['id' => 'a'], 'quantity' => '1']]], '/line_items/0/quantity'];
        yield 'quantity missing' => ['create_cart', ['line_items' => [['item' => ['id' => 'a']]]], '/line_items/0/quantity'];
        yield 'buyer not an object' => ['create_cart', ['line_items' => [['item' => ['id' => 'a'], 'quantity' => 1]], 'buyer' => 'x'], '/buyer'];
        yield 'buyer email not a string' => ['create_cart', ['line_items' => [['item' => ['id' => 'a'], 'quantity' => 1]], 'buyer' => ['email' => 1]], '/buyer/email'];
        yield 'attribution value not a string' => ['create_cart', ['line_items' => [['item' => ['id' => 'a'], 'quantity' => 1]], 'attribution' => ['utm' => 1]], '/attribution/utm'];
        yield 'discount codes not strings' => ['create_cart', ['line_items' => [['item' => ['id' => 'a'], 'quantity' => 1]], 'discounts' => ['codes' => [1]]], '/discounts/codes/0'];
        yield 'context payment not an object' => ['search_catalog', ['context' => ['payment' => ['x']]], '/context/payment/0'];
        yield 'context payment handler missing' => ['search_catalog', ['context' => ['payment' => [[]]]], '/context/payment/0/handler'];
        yield 'query not a string' => ['search_catalog', ['query' => 5], '/query'];
        yield 'pagination limit not an integer' => ['search_catalog', ['pagination' => ['limit' => 'ten']], '/pagination/limit'];
        yield 'filters price min not an integer' => ['search_catalog', ['filters' => ['price' => ['min' => 'x']]], '/filters/price/min'];
        yield 'lookup ids missing is empty' => ['get_product', [], '/id'];
        yield 'selected not a list' => ['get_product', ['id' => 'p', 'selected' => 'x'], '/selected'];
        yield 'selected label missing' => ['get_product', ['id' => 'p', 'selected' => [['name' => 'Size']]], '/selected/0/label'];
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    #[Test]
    #[DataProvider('invalidRequests')]
    public function aMalformedRequestIsRefusedAsInvalidAndNamesThePath(string $operation, array $payload, string $path): void
    {
        $codec = str_ends_with($operation, '_cart') ? new CartCodec0825() : new CatalogCodec0825();

        try {
            $codec->decode($this->operation($operation), $payload);
            self::fail('Expected a protocol exception.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::InvalidRequest, $exception->errorCode);
            self::assertStringContainsString('"' . $path . '"', $exception->getMessage());
            self::assertSame($path, $exception->details[0]['path'] ?? null);
            self::assertSame($exception->getMessage(), $exception->details[0]['content']);
        }
    }

    #[Test]
    public function aLookupWithoutIdsIsAProtocolFreeDomainRefusal(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new CatalogCodec0825())->decode($this->operation('lookup_catalog'), ['ids' => []]);
    }

    #[Test]
    public function theCommonCodecEncodesTheOpenMembersAndOmitsWhatIsEmpty(): void
    {
        $codec = new CommonCodec0825();

        self::assertSame(['x' => 1, 'first_name' => 'Jane', 'email' => 'j@x.example'], $codec->encodeBuyer(new Buyer('Jane', null, 'j@x.example', null, ['x' => 1])));
        self::assertSame('{}', json_encode($codec->encodeBuyer(new Buyer())));
        self::assertSame('{}', json_encode($codec->encodeContext(new Context())));
        self::assertSame('{}', json_encode($codec->encodeSignals(new Signals())));
        self::assertSame('{}', json_encode($codec->encodeAttribution(new Attribution())));
        self::assertSame('{}', json_encode($codec->encodeActions(new Actions())));
        self::assertInstanceOf(JsonObject::class, $codec->encodeSignals(new Signals()));
        self::assertSame(['a' => '1'], $codec->encodeAttribution(new Attribution(['a' => '1'])));
        self::assertSame(['dev.ucp.buyer_ip' => '1.1.1.1'], $codec->encodeSignals(new Signals(['dev.ucp.buyer_ip' => '1.1.1.1'])));
    }

    #[Test]
    public function theCommonCodecEncodesAContextWithPaymentsAndEligibility(): void
    {
        $context = new Context('DE', 'BE', '10115', 'Berlin', 'gift', 'de', 'EUR', ['com.example.member'], [new PaymentContext('com.example.pay', ['card']), new PaymentContext('com.example.other')]);

        $current = (new CommonCodec0825())->encodeContext($context);
        $previous = (new CommonCodec0408())->encodeContext($context);

        self::assertIsArray($current);
        self::assertSame('Berlin', $current['location']);
        self::assertSame([['handler' => 'com.example.pay', 'types' => ['card']], ['handler' => 'com.example.other']], $current['payment']);
        self::assertSame(['com.example.member'], $current['eligibility']);
        self::assertIsArray($previous);
        self::assertArrayNotHasKey('location', $previous);
    }

    #[Test]
    public function theCommonCodecEncodesPoliciesAndActions(): void
    {
        $codec = new CommonCodec0825();

        self::assertSame(
            ['type' => 'dev.ucp.common.returns', 'description' => ['plain' => '30 days'], 'applies_to' => ['product'], 'url' => 'https://shop.example/r'],
            $codec->encodePolicy(new Policy('dev.ucp.common.returns', Description::plain('30 days'), ['product'], 'https://shop.example/r')),
        );
        self::assertSame(['type' => 'x.y', 'description' => ['plain' => 'd']], $codec->encodePolicy(new Policy('x.y', Description::plain('d'))));
        self::assertSame(
            ['com.example.pay' => [['id' => 'a'], ['id' => 'b', 'config' => ['k' => 'v']]]],
            $codec->encodeActions(new Actions(['com.example.pay' => [new ActionInstance('a'), new ActionInstance('b', ['k' => 'v'])]])),
        );
    }

    #[Test]
    public function theTwoVersionsDeclareTheirHooks(): void
    {
        self::assertTrue((new CommonCodec0825())->carriesStructuredUnits());
        self::assertTrue((new CommonCodec0825())->carriesActionsAndPolicies());
        self::assertTrue((new CommonCodec0825())->carriesContextLocation());
        self::assertFalse((new CommonCodec0408())->carriesStructuredUnits());
        self::assertFalse((new CommonCodec0408())->carriesActionsAndPolicies());
        self::assertFalse((new CommonCodec0408())->carriesContextLocation());
    }

    private function operation(string $name): OperationDefinition
    {
        return new OperationDefinition($name, 'cap.x', 'POST', '/x');
    }
}
