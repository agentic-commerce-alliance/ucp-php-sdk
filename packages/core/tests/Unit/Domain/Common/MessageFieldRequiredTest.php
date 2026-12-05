<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Domain\Common;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Common\Message;
use Ucp\Sdk\Domain\Common\MessageType;
use Ucp\Sdk\Error\MessageSeverity;

#[CoversClass(Message::class)]
final class MessageFieldRequiredTest extends TestCase
{
    #[Test]
    public function aRequiredFieldIsARecoverableErrorAtItsPath(): void
    {
        $message = Message::fieldRequired('$.buyer.email', 'Buyer email is required');

        self::assertEquals(
            new Message(MessageType::Error, 'Buyer email is required', 'field_required', '$.buyer.email', severity: MessageSeverity::Recoverable),
            $message,
        );
    }
}
