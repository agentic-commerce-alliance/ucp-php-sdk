<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Bridge;

use Symfony\Contracts\EventDispatcher\EventDispatcherInterface as SymfonyEventDispatcherInterface;
use Ucp\Sdk\Service\EventDispatcherInterface;

/**
 * Adapts Symfony's event dispatcher to the SDK's {@see EventDispatcherInterface}.
 */
final class SymfonyEventDispatcherBridge implements EventDispatcherInterface
{
    public function __construct(private readonly ?SymfonyEventDispatcherInterface $dispatcher = null)
    {
    }

    public function dispatch(object $event): object
    {
        if ($this->dispatcher === null) {
            return $event;
        }

        return $this->dispatcher->dispatch($event);
    }
}
