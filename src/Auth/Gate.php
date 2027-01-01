<?php

declare(strict_types=1);

namespace Ardesia\Auth;

use Ardesia\Container\Container;
use Ardesia\Http\HttpException;
use LogicException;
use ReflectionClass;

/**
 * Asks the policy of a model whether the current user may do something:
 * $gate->authorize('update', $post) calls PostPolicy::update($user, $post).
 */
final readonly class Gate
{
    public function __construct(private Auth $auth, private Container $scope)
    {
    }

    /** @param object|class-string $subject a model, or its class when there is no model yet */
    public function allows(string $action, object|string $subject, mixed ...$more): bool
    {
        $class = is_object($subject) ? $subject::class : $subject;
        $policy = (new ReflectionClass($class)->getAttributes(Policy::class)[0] ?? null)?->newInstance()->class
            ?? throw new LogicException("The class [{$class}] has no Policy attribute.");

        if (! method_exists($policy, $action)) {
            throw new LogicException("The policy [{$policy}] says nothing about [{$action}].");
        }

        $user = $this->auth->user();
        $arguments = is_object($subject) ? [$user, $subject, ...array_values($more)] : [$user, ...array_values($more)];
        $asksForUser = new \ReflectionMethod($policy, $action)->getParameters()[0] ?? null;

        // A visitor who is not logged in is allowed only where the policy accepts null.
        return ($user !== null || $asksForUser?->allowsNull() === true) && $this->scope->make($policy)->{$action}(...$arguments) === true;
    }

    /** @param object|class-string $subject */
    public function denies(string $action, object|string $subject, mixed ...$more): bool
    {
        return ! $this->allows($action, $subject, ...$more);
    }

    /**
     * Stop the request with a 403 when it is not allowed.
     *
     * @param object|class-string $subject
     */
    public function authorize(string $action, object|string $subject, mixed ...$more): void
    {
        if ($this->denies($action, $subject, ...$more)) {
            throw HttpException::forbidden('You are not allowed to do this.');
        }
    }
}
