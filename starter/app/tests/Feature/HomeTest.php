<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class HomeTest extends TestCase
{
    #[Test]
    public function the_home_page_answers(): void
    {
        $this->get('/')->assertOk()->assertSee('My app');
    }
}
