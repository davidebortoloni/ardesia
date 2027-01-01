<?php

declare(strict_types=1);

use Ardesia\Foundation\Application;

return Application::configure(dirname(__DIR__))->routes('routes/api.php')->create();
