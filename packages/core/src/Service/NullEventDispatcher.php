<?php

declare(strict_types=1);

namespace Ucp\Sdk\Service;

final class NullEventDispatcher implements EventDispatcherInterface
{
    public function dispatch(object $event): object
    {
        return $event;
    }
}
