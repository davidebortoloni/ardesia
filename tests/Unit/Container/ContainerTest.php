<?php

declare(strict_types=1);

namespace Ardesia\Tests\Unit\Container;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ardesia\Container\Container;
use Ardesia\Container\ContainerException;
use Ardesia\Container\Scoped;
use Ardesia\Container\Singleton;

final class ContainerTest extends TestCase
{
    #[Test]
    public function it_builds_a_class_from_its_constructor_types(): void
    {
        $car = new Container()->make(Car::class);

        self::assertSame('v8', $car->engine->name);
    }

    #[Test]
    public function transient_objects_are_new_every_time(): void
    {
        $container = new Container();

        self::assertNotSame($container->make(Engine::class), $container->make(Engine::class));
    }

    #[Test]
    public function singletons_are_shared_between_scopes(): void
    {
        $container = new Container();

        self::assertSame($container->scope()->make(Clock::class), $container->scope()->make(Clock::class));
    }

    #[Test]
    public function scoped_objects_are_shared_only_inside_their_scope(): void
    {
        $container = new Container();
        $first = $container->scope();

        self::assertSame($first->make(CurrentUser::class), $first->make(CurrentUser::class));
        self::assertNotSame($first->make(CurrentUser::class), $container->scope()->make(CurrentUser::class));
    }

    #[Test]
    public function a_singleton_cannot_capture_a_scoped_service(): void
    {
        $this->expectException(ContainerException::class);
        $this->expectExceptionMessage('is scoped');

        new Container()->scope()->make(LeakySingleton::class);
    }

    #[Test]
    public function an_instance_given_to_a_scope_does_not_leak(): void
    {
        $container = new Container();
        $scope = $container->scope();
        $scope->instance(Engine::class, new Engine('electric'));

        self::assertSame('electric', $scope->make(Car::class)->engine->name);
        self::assertSame('v8', $container->scope()->make(Car::class)->engine->name);
    }

    #[Test]
    public function interfaces_resolve_to_what_is_bound(): void
    {
        $container = new Container();
        $container->singleton(Fuel::class, Petrol::class);

        self::assertInstanceOf(Petrol::class, $container->make(Fuel::class));
        self::assertSame($container->make(Fuel::class), $container->make(Fuel::class));
    }

    #[Test]
    public function an_unbound_interface_is_reported(): void
    {
        $this->expectException(ContainerException::class);
        $this->expectExceptionMessage(Fuel::class);

        new Container()->make(Fuel::class);
    }

    #[Test]
    public function circular_dependencies_are_reported_with_their_chain(): void
    {
        $this->expectException(ContainerException::class);
        $this->expectExceptionMessage(Chicken::class.' -> '.Egg::class.' -> '.Chicken::class);

        new Container()->make(Chicken::class);
    }

    #[Test]
    public function call_mixes_given_and_injected_arguments(): void
    {
        $result = new Container()->call(
            fn (Engine $engine, int $speed, string $unit = 'km/h'): string => "{$engine->name} {$speed} {$unit}",
            ['speed' => 130],
        );

        self::assertSame('v8 130 km/h', $result);
    }

    #[Test]
    public function given_arguments_never_change_the_shared_instance(): void
    {
        $container = new Container();
        $container->singleton(Engine::class);

        self::assertSame('custom', $container->make(Engine::class, ['name' => 'custom'])->name);
        self::assertSame('v8', $container->make(Engine::class)->name);
    }
}

final readonly class Engine
{
    public function __construct(public string $name = 'v8')
    {
    }
}

final readonly class Car
{
    public function __construct(public Engine $engine)
    {
    }
}

#[Singleton]
final class Clock
{
}

#[Scoped]
final class CurrentUser
{
}

#[Singleton]
final readonly class LeakySingleton
{
    public function __construct(public CurrentUser $user)
    {
    }
}

interface Fuel
{
}

final class Petrol implements Fuel
{
}

final readonly class Chicken
{
    public function __construct(public Egg $egg)
    {
    }
}

final readonly class Egg
{
    public function __construct(public Chicken $chicken)
    {
    }
}
