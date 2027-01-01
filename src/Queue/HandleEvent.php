<?php

declare(strict_types=1);

namespace Ardesia\Queue;

use Ardesia\Container\Container;
use Ardesia\Events\Listeners;
use LogicException;

/** Runs a listener with the Queued attribute. */
final readonly class HandleEvent implements Job, Wrapper
{
    /**
     * @param class-string $listener
     * @param class-string $event
     * @param array<string, mixed> $data
     */
    public function __construct(public string $listener, public string $event, public array $data)
    {
    }

    public function handle(Container $scope, Listeners $listeners): void
    {
        $known = array_find_key($listeners->all(), fn (array $found, string $class): bool => is_a($this->event, $class, true) && in_array($this->listener, $found, true));

        if ($known === null) {
            throw new LogicException("{$this->listener} no longer listens to {$this->event}.");
        }

        Listeners::call($scope, $this->listener, Payload::build($this->event, $this->data));
    }

    public function wrapped(): string
    {
        return $this->listener;
    }
}
