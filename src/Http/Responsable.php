<?php

declare(strict_types=1);

namespace Ardesia\Http;

interface Responsable
{
    public function toResponse(Request $request): Response;
}
