<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Domain\Checkout;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Checkout\CheckoutMessage;

#[CoversClass(CheckoutMessage::class)]
final class CheckoutMessageTest extends TestCase
{
    #[Test]
    public function aRequiredFieldIsARecoverableErrorAtItsPath(): void
    {
        $message = CheckoutMessage::fieldRequired('$.buyer.email', 'Buyer email is required');

        self::assertEquals(
            new CheckoutMessage('error', 'Buyer email is required', 'field_required', '$.buyer.email', null, 'recoverable'),
            $message,
        );
    }
}
