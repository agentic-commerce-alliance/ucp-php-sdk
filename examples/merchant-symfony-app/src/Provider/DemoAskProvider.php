<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\Provider;

use Ucp\Sdk\Domain\Capability\AskRequest;
use Ucp\Sdk\Domain\Capability\AskResult;
use Ucp\Sdk\Domain\Common\Description;
use Ucp\Sdk\Domain\Common\Message;
use Ucp\Sdk\Domain\Common\MessageType;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\AskProviderInterface;

/**
 * Answers from a fixed list of public facts. It keeps no history and looks up no resource, so it
 * says so when the question names a conversation or an id.
 */
final class DemoAskProvider implements AskProviderInterface
{
    private const ANSWERS = [
        'return' => 'Unused items can be returned within 30 days.',
        'ship' => 'We ship within Germany and Austria.',
        'store' => 'Our stores are in Berlin and Munich.',
    ];

    public function ask(AskRequest $request, RequestContext $context): AskResult
    {
        $messages = [];

        if ($request->conversation !== null) {
            $messages[] = new Message(MessageType::Info, 'The conversation is not available; this answer stands alone.', 'not_found', '$.conversation.id');
        }

        foreach (array_keys($request->ids) as $index) {
            $messages[] = new Message(MessageType::Info, 'This reference was not used for the answer.', 'not_found', sprintf('$.ids[%d]', $index));
        }

        foreach (self::ANSWERS as $topic => $answer) {
            if (str_contains(strtolower($request->query), $topic)) {
                return new AskResult(Description::plain($answer), messages: $messages);
            }
        }

        return new AskResult(
            Description::plain('I can answer questions about returns, shipping and our stores. Nothing was changed in your cart, checkout or orders.'),
            messages: $messages,
        );
    }
}
