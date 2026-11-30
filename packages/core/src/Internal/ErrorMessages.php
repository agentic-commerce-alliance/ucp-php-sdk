<?php

declare(strict_types=1);

namespace Ucp\Sdk\Internal;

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
}
