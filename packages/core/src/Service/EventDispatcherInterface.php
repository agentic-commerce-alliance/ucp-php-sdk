<?php

declare(strict_types=1);

namespace Ucp\Sdk\Service;

/**
 * Where the SDK announces what happened (`Ucp\Sdk\Event\*`). Same shape as PSR-14's dispatcher,
 * without the package, so core stays dependency-free.
 */
interface EventDispatcherInterface
{
    /**
     * @template T of object
     *
     * @param T $event
     *
     * @return T
     */
    public function dispatch(object $event): object;
}
