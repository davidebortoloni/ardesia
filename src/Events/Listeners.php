<?php

declare(strict_types=1);

namespace Ardesia\Events;

use Ardesia\Container\Container;
use InvalidArgumentException;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionUnionType;

/**
 * Which listeners care about which events. A listener is connected to an event
 * by the type of the first parameter of its handle() method.
 */
final class Listeners
{
    /** @var array<class-string, list<class-string>> */
    private array $listeners = [];

    /** @param class-string ...$listeners */
    public function add(string ...$listeners): void
    {
        foreach ($listeners as $listener) {
            foreach (self::eventsOf($listener) as $event) {
                $this->listeners[$event][] = $listener;
            }
        }
    }

    /** @return list<class-string> also those of its parents and interfaces */
    public function for(object $event): array
    {
        $found = [];

        foreach ($this->listeners as $class => $listeners) {
            if ($event instanceof $class) {
                $found = [...$found, ...$listeners];
            }
        }

        return array_values(array_unique($found));
    }

    /**
     * The event goes to the first parameter; the others are injected.
     *
     * @param class-string $listener
     */
    public static function call(Container $scope, string $listener, object $event): void
    {
        $handle = [$scope->make($listener), 'handle'];

        if (is_callable($handle)) {
            $scope->call($handle, [new ReflectionMethod($listener, 'handle')->getParameters()[0]->getName() => $event]);
        }
    }

    /** @return array<class-string, list<class-string>> */
    public function all(): array
    {
        return $this->listeners;
    }

    /**
     * @param class-string $listener
     *
     * @return list<class-string>
     */
    private static function eventsOf(string $listener): array
    {
        $type = method_exists($listener, 'handle') ? (new ReflectionMethod($listener, 'handle')->getParameters()[0] ?? null)?->getType() : null;
        $types = $type instanceof ReflectionUnionType ? $type->getTypes() : [$type];
        $events = [];

        foreach ($types as $one) {
            $name = $one instanceof ReflectionNamedType ? $one->getName() : '';
            $events[] = class_exists($name) || interface_exists($name)
                ? $name
                : throw new InvalidArgumentException("The first parameter of {$listener}::handle() must have the class of an event as its type.");
        }

        return $events;
    }
}
