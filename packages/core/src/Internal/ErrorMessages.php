<?php

declare(strict_types=1);

namespace Ucp\Sdk\Internal;

use Ucp\Sdk\Domain\Common\Message;
use Ucp\Sdk\Error\ProtocolError;

/**
 * Shapes an error's detail lines as `messages[]` entries (`common/types/message_error.json`).
 *
 * @internal
 */
final class ErrorMessages
{
    /**
     * @return list<array<string, string>>
     */
    public static function fromDetails(ProtocolError $error): array
    {
        $messages = [];

        foreach ($error->details as $detail) {
            $message = [
                'type' => 'error',
                'code' => $error->descriptor->ucpCode,
                'content' => $detail['content'],
                'severity' => $error->descriptor->severity->value,
            ];

            if ($detail['path'] !== null) {
                $message['path'] = $detail['path'];
            }

            $messages[] = $message;
        }

        return $messages;
    }

    /**
     * A business outcome's own error messages, in order, as `common/types/message_error.json` entries.
     *
     * @return list<array<string, string>>
     */
    public static function fromMessages(ProtocolError $error): array
    {
        /** @var list<array<string, string>> $entries */
        $entries = array_map(static function (Message $message) use ($error): array {
            $entry = [
                'type' => 'error',
                'code' => (string) $message->code,
                'content' => $message->content,
                'severity' => ($message->severity ?? $error->descriptor->severity)->value,
            ];

            if ($message->path !== null) {
                $entry['path'] = $message->path;
            }

            if ($message->contentType !== 'plain') {
                $entry['content_type'] = $message->contentType;
            }

            return $entry;
        }, $error->messages);

        return $entries;
    }
}
