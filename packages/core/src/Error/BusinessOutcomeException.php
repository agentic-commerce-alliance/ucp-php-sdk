<?php

declare(strict_types=1);

namespace Ucp\Sdk\Error;

use Ucp\Sdk\Domain\Common\Message;
use Ucp\Sdk\Domain\Common\MessageType;

/**
 * A business rule refused the operation with a capability-defined code (`out_of_stock`,
 * `discount_invalid`, ...). It renders as HTTP 200 with `ucp.status = "error"`.
 *
 * Codes the catalog knows (`not_found`, `capabilities_incompatible`) keep their registered
 * severity; any other code is free-form, as `common/types/error_code.json` allows.
 *
 * A refusal with several reasons carries them all through `withMessages()`; the error response's
 * `messages[]` lists every one.
 */
final class BusinessOutcomeException extends \RuntimeException implements UcpErrorCodeProviderInterface
{
    /**
     * @var list<Message>
     */
    private array $messages = [];

    public function __construct(
        public readonly string $errorCode,
        string $content,
        public readonly MessageSeverity $severity = MessageSeverity::Unrecoverable,
        public readonly ?string $path = null,
        public readonly ?string $continueUrl = null,
    ) {
        if (trim($errorCode) === '') {
            throw new \InvalidArgumentException('A business error needs a code.');
        }

        parent::__construct($content);
    }

    /**
     * Refuses the operation for several reasons at once. The first message names the exception
     * (code, content, severity and path); the response lists all of them in order.
     *
     * @param list<Message> $messages one or more error messages
     *
     * @throws \InvalidArgumentException when the list is empty or holds anything but error messages
     */
    public static function withMessages(array $messages, ?string $continueUrl = null): self
    {
        if ($messages === []) {
            throw new \InvalidArgumentException('A business error needs at least one message.');
        }

        foreach ($messages as $message) {
            if ($message->type !== MessageType::Error) {
                throw new \InvalidArgumentException('A business error lists error messages only.');
            }
        }

        $first = $messages[0];

        $exception = new self((string) $first->code, $first->content, $first->severity ?? MessageSeverity::Unrecoverable, $first->path, $continueUrl);
        $exception->messages = $messages;

        return $exception;
    }

    /**
     * Every error to render; empty when the exception was built with the constructor, which renders
     * the one error its arguments describe.
     *
     * @return list<Message>
     */
    public function messages(): array
    {
        return $this->messages;
    }

    public function ucpErrorCode(): string
    {
        return $this->errorCode;
    }
}
