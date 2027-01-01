<?php

declare(strict_types=1);

namespace Ardesia\Console;

use RuntimeException;

/** The command line is wrong: the message is for the person who typed it. */
final class ConsoleException extends RuntimeException
{
}
