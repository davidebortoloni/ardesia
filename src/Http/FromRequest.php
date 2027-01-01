<?php

declare(strict_types=1);

namespace Ardesia\Http;

use Ardesia\Container\Container;

/**
 * A class that builds itself from the request, such as a validated form.
 */
interface FromRequest
{
    public static function fromRequest(Request $request, Container $container): static;
}
