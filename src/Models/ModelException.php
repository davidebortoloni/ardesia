<?php

declare(strict_types=1);

namespace Ardesia\Models;

use LogicException;

/** A model is described or used in a way that cannot work. */
final class ModelException extends LogicException
{
}
