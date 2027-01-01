<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Domain\Capability;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Capability\DailyHour;
use Ucp\Sdk\Domain\Capability\DayOfWeek;
use Ucp\Sdk\Domain\Capability\EarningBreakdown;
use Ucp\Sdk\Domain\Capability\EarningForecast;
use Ucp\Sdk\Domain\Capability\ExceptionHour;
use Ucp\Sdk\Domain\Capability\GeoPoint;
use Ucp\Sdk\Domain\Capability\Locality;
use Ucp\Sdk\Domain\Capability\Location;
use Ucp\Sdk\Domain\Capability\LocationDistance;
use Ucp\Sdk\Domain\Capability\LocationLookupRequest;
use Ucp\Sdk\Domain\Capability\LocationLookupResult;
use Ucp\Sdk\Domain\Capability\LocationMatch;
use Ucp\Sdk\Domain\Capability\LocationPage;
use Ucp\Sdk\Domain\Capability\LocationSearchRequest;
use Ucp\Sdk\Domain\Capability\LocationSearchResult;
use Ucp\Sdk\Domain\Capability\LocationServes;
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
#[CoversClass(DailyHour::class)]
#[CoversClass(ExceptionHour::class)]
#[CoversClass(LocationServes::class)]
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

        new Location('s1', 'Store', hours: [new DailyHour(DayOfWeek::Monday, '09:00', '17:00')]);
    }

    #[Test]
    public function exceptionHoursWithoutATimezoneAreRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Location('s1', 'Store', exceptionHours: [new ExceptionHour('2026-12-25', '2026-12-25')]);
    }

    #[Test]
    public function aLocationWithHoursAndATimezoneIsValid(): void
    {
        $location = new Location('s1', 'Store', hours: [new DailyHour(DayOfWeek::Monday, '09:00', '17:00')], timezone: 'Europe/Berlin');

        self::assertSame('Europe/Berlin', $location->timezone);
    }

    #[Test]
    public function dailyHoursRefuseATimeThatIsNotHoursAndMinutes(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new DailyHour(DayOfWeek::Monday, '9:00', '17:00');
    }

    #[Test]
    public function dailyHoursRefuseAClosingTimePastTwentyThreeFiftyNine(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new DailyHour(DayOfWeek::Monday, '09:00', '24:00');
    }

    #[Test]
    public function anExceptionWithoutTimesIsAFullClosure(): void
    {
        $closure = new ExceptionHour('2026-12-24', '2026-12-26', title: 'Christmas');

        self::assertNull($closure->opens);
        self::assertNull($closure->closes);
        self::assertSame('Christmas', $closure->title);
    }

    #[Test]
    public function anExceptionRefusesADateThatIsNotACalendarDate(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ExceptionHour('2026-02-30', '2026-03-01');
    }

    #[Test]
    public function anExceptionRefusesAValidThroughThatIsNotADate(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ExceptionHour('2026-12-24', '24.12.2026');
    }

    #[Test]
    public function anExceptionRefusesOpensWithoutCloses(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ExceptionHour('2026-12-24', '2026-12-24', '10:00');
    }

    #[Test]
    public function anExceptionRefusesClosesWithoutOpens(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ExceptionHour('2026-12-24', '2026-12-24', closes: '14:00');
    }

    #[Test]
    public function anExceptionRefusesATimeThatIsNotHoursAndMinutes(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ExceptionHour('2026-12-24', '2026-12-24', '10:00', '14:00:00');
    }

    #[Test]
    public function servesTakesExactlyOneMember(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new LocationServes(new GeoPoint(1.0, 2.0), new Locality('DE'));
    }

    #[Test]
    public function servesRefusesNoMemberAtAll(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new LocationServes();
    }

    #[Test]
    public function servesRefusesTwoExtensionMembers(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new LocationServes(extensions: ['com.example.a' => 1, 'com.example.b' => 2]);
    }

    #[Test]
    public function servesAcceptsASingleExtensionMember(): void
    {
        $serves = new LocationServes(extensions: ['com.example.zone' => 'north']);

        self::assertSame(['com.example.zone' => 'north'], $serves->extensions);
    }

    #[Test]
    public function servesRefusesAnAreaWithoutCountryRegionOrPostalCode(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new LocationServes(address: new Locality('', null, null, ['com.example.district' => 'Mitte']));
    }

    #[Test]
    public function servesAcceptsAnAreaNamedByItsPostalCodeAlone(): void
    {
        $serves = new LocationServes(address: new Locality(postalCode: '10117'));

        self::assertSame('10117', $serves->address?->postalCode);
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
