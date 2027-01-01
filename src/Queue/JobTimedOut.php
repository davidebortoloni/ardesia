<?php

declare(strict_types=1);

namespace Ardesia\Queue;

use RuntimeException;

final class JobTimedOut extends RuntimeException
{
}
