<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Domain\Capability;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Capability\EarningBreakdown;
use Ucp\Sdk\Domain\Capability\EarningForecast;
use Ucp\Sdk\Domain\Capability\GeoPoint;
use Ucp\Sdk\Domain\Capability\Location;
use Ucp\Sdk\Domain\Capability\LocationDistance;
use Ucp\Sdk\Domain\Capability\LocationLookupRequest;
use Ucp\Sdk\Domain\Capability\LocationLookupResult;
use Ucp\Sdk\Domain\Capability\LocationMatch;
use Ucp\Sdk\Domain\Capability\LocationPage;
use Ucp\Sdk\Domain\Capability\LocationSearchRequest;
use Ucp\Sdk\Domain\Capability\LocationSearchResult;
use Ucp\Sdk\Domain\Capability\LoyaltyEnrichmentRequest;
use Ucp\Sdk\Domain\Capability\LoyaltyMembership;
use Ucp\Sdk\Domain\Capability\MembershipReward;
use Ucp\Sdk\Domain\Capability\MembershipTier;
use Ucp\Sdk\Domain\Capability\MembershipTierBenefit;
use Ucp\Sdk\Domain\Capability\PermalinkItem;
use Ucp\Sdk\Domain\Capability\PermalinkRedirect;
use Ucp\Sdk\Domain\Capability\RewardCurrency;
use Ucp\Sdk\Domain\Common\Message;
use Ucp\Sdk\Domain\Common\MessageType;

#[CoversClass(GeoPoint::class)]
#[CoversClass(LocationDistance::class)]
#[CoversClass(Location::class)]
#[CoversClass(LocationPage::class)]
#[CoversClass(LocationMatch::class)]
#[CoversClass(LocationSearchRequest::class)]
#[CoversClass(LocationLookupRequest::class)]
#[CoversClass(LocationSearchResult::class)]
#[CoversClass(LocationLookupResult::class)]
#[CoversClass(RewardCurrency::class)]
#[CoversClass(EarningBreakdown::class)]
#[CoversClass(EarningForecast::class)]
#[CoversClass(MembershipReward::class)]
#[CoversClass(MembershipTierBenefit::class)]
#[CoversClass(MembershipTier::class)]
#[CoversClass(LoyaltyMembership::class)]
#[CoversClass(LoyaltyEnrichmentRequest::class)]
#[CoversClass(PermalinkItem::class)]
#[CoversClass(PermalinkRedirect::class)]
final class CapabilityValueObjectsTest extends TestCase
{
    #[Test]
    public function aLatitudeOutsideMinus90To90IsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new GeoPoint(90.1, 0.0);
    }

    #[Test]
    public function aLongitudeOutsideMinus180To180IsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new GeoPoint(0.0, -180.1);
    }

    #[Test]
    public function theCoordinateBoundsThemselvesAreValid(): void
    {
        $point = new GeoPoint(-90.0, 180.0);

        self::assertSame(-90.0, $point->latitude);
        self::assertSame(180.0, $point->longitude);
    }

    #[Test]
    public function aNegativeSearchRadiusIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new LocationDistance(new GeoPoint(0.0, 0.0), -1.0);
    }

    #[Test]
    public function aZeroRadiusIsAValidInclusiveBound(): void
    {
        self::assertSame(0.0, (new LocationDistance(new GeoPoint(1.0, 2.0), 0.0))->maxMeters);
    }

    #[Test]
    public function aLocationNeedsAnIdAndAName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Location(' ', 'Store');
    }

    #[Test]
    public function aLocationNeedsANameToo(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Location('s1', '');
    }

    #[Test]
    public function regularHoursWithoutATimezoneAreRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Location('s1', 'Store', hours: [['day_of_week' => 'monday']]);
    }

    #[Test]
    public function exceptionHoursWithoutATimezoneAreRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Location('s1', 'Store', exceptionHours: [['date' => '2026-12-25']]);
    }

    #[Test]
    public function aLocationWithHoursAndATimezoneIsValid(): void
    {
        $location = new Location('s1', 'Store', hours: [['day_of_week' => 'monday']], timezone: 'Europe/Berlin');

        self::assertSame('Europe/Berlin', $location->timezone);
    }

    #[Test]
    public function aPageWithAFollowingPageNeedsACursor(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new LocationPage(true);
    }

    #[Test]
    public function aNegativeTotalCountIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new LocationPage(false, null, -1);
    }

    #[Test]
    public function aLookupMatchMustNameTheIdentifiersThatResolvedToIt(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new LocationMatch(new Location('s1', 'Store'), []);
    }

    #[Test]
    public function aSearchPageSizeBelowOneIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new LocationSearchRequest(limit: 0);
    }

    #[Test]
    public function aLookupWithoutIdentifiersIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new LocationLookupRequest([]);
    }

    #[Test]
    public function resultsKeepWhatTheProviderReturned(): void
    {
        $location = new Location('s1', 'Store');
        $match = new LocationMatch($location, ['S1']);
        $info = new Message(MessageType::Info, 'note');
        $warning = new Message(MessageType::Warning, 'capped', 'batch_limit_applied');

        $search = new LocationSearchResult([$location], new LocationPage(false), [$info]);
        $lookup = new LocationLookupResult([$match], [$warning]);

        self::assertSame([$location], $search->locations);
        self::assertSame([$info], $search->messages);
        self::assertSame(['S1'], $lookup->matches[0]->inputs);
        self::assertSame([$warning], $lookup->messages);
    }

    #[Test]
    public function aRewardCurrencyNeedsANameAndACode(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new RewardCurrency('Points', '');
    }

    #[Test]
    public function aRewardCurrencyCannotHaveNegativeDecimalPlaces(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new RewardCurrency('Points', 'PTS', -1);
    }

    #[Test]
    public function anEarningBreakdownNeedsAnIdAndADescription(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new EarningBreakdown('', 10, 'Base');
    }

    #[Test]
    public function anEarningBreakdownCannotBeNegative(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new EarningBreakdown('base', -1, 'Base');
    }

    #[Test]
    public function anEarningForecastCannotBeNegative(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new EarningForecast(-1);
    }

    #[Test]
    public function aTierBenefitNeedsAnIdAndADescription(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new MembershipTierBenefit('free-shipping', ' ');
    }

    #[Test]
    public function aTierNeedsAnIdAndAName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new MembershipTier('gold', '');
    }

    #[Test]
    public function aMembershipNeedsAnIdAndAName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new LoyaltyMembership('', 'Gold', false);
    }

    #[Test]
    public function aProvisionalMembershipMustNotExposeADisplayId(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new LoyaltyMembership('m1', 'Gold', true, '1234');
    }

    #[Test]
    public function aKnownMembershipMayCarryADisplayIdTiersAndRewards(): void
    {
        $reward = new MembershipReward(new RewardCurrency('Points', 'PTS'), new EarningForecast(5, [new EarningBreakdown('base', 5, 'Base')]));
        $membership = new LoyaltyMembership('m1', 'Gold', false, '1234', [new MembershipTier('gold', 'Gold', [new MembershipTierBenefit('ship', 'Free shipping')])], [$reward]);

        self::assertSame('1234', $membership->displayId);
        self::assertSame($reward, $membership->rewards[0]);
        self::assertSame('ship', $membership->tiers[0]->benefits[0]->id);
    }

    #[Test]
    public function theEnrichmentRequestCarriesTheOperationClaimsAndResponse(): void
    {
        $request = new LoyaltyEnrichmentRequest('create_cart', ['com.example.club'], ['id' => 'c1']);

        self::assertSame('create_cart', $request->operation);
        self::assertSame(['com.example.club'], $request->claims);
        self::assertSame(['id' => 'c1'], $request->response);
    }

    #[Test]
    public function aPermalinkItemNeedsAnIdAndAPositiveQuantity(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PermalinkItem('', 1);
    }

    #[Test]
    public function aPermalinkItemQuantityMustBePositive(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PermalinkItem('sku', 0);
    }

    #[Test]
    public function aRedirectNeedsAControlCharacterFreeDestination(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PermalinkRedirect("https://shop.example/\r\nSet-Cookie: x=1");
    }

    #[Test]
    public function aRedirectNeedsADestination(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PermalinkRedirect('');
    }
}
