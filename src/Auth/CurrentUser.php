<?php

declare(strict_types=1);

namespace Ardesia\Auth;

use Ardesia\Container\Container;
use Ardesia\Container\ResolvesParameter;
use Attribute;

/** Gives a controller the user who is logged in: #[CurrentUser] User $user. */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class CurrentUser implements ResolvesParameter
{
    public function resolve(Container $container): mixed
    {
        return $container->make(Auth::class)->userOrFail();
    }
}
