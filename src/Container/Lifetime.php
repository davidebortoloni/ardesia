<?php

declare(strict_types=1);

namespace Ardesia\Container;

enum Lifetime
{
    /** A new object every time. */
    case Transient;

    /** One object per scope: one HTTP request, one queued job, one command. */
    case Scoped;

    /** One object for the whole process. */
    case Singleton;
}
