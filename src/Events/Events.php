<?php

declare(strict_types=1);

namespace Ardesia\Events;

use Ardesia\Container\Container;
use Ardesia\Container\Scoped;
use Ardesia\Queue\HandleEvent;
use Ardesia\Queue\Payload;
use Ardesia\Queue\Queue;
use Ardesia\Queue\Queued;
use ReflectionClass;

/**
 * Tells the rest of the application that something happened. An event is any
 * object; who dispatches it does not know who listens.
 */
#[Scoped]
final readonly class Events
{
    public function __construct(private Listeners $listeners, private Container $scope)
    {
    }

    /**
     * @template T of object
     *
     * @param T $event
     *
     * @return T
     */
    public function dispatch(object $event): object
    {
        foreach ($this->listeners->for($event) as $listener) {
            $queued = new ReflectionClass($listener)->getAttributes(Queued::class)[0] ?? null;

            if ($queued !== null) {
                $this->scope->make(Queue::class)->push(new HandleEvent($listener, $event::class, Payload::values($event)), $queued->newInstance());

                continue;
            }

            Listeners::call($this->scope, $listener, $event);
        }

        return $event;
    }
}
