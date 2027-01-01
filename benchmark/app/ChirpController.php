<?php

declare(strict_types=1);

namespace App;

use App\Models\Chirp;
use Ardesia\Pagination\Page;
use Ardesia\Pagination\PageRequest;

final readonly class ChirpController
{
    /** @return Page<Chirp> */
    public function index(PageRequest $page): Page
    {
        return Chirp::query()->with('author')->orderByDesc('id')->paginate($page->size(50));
    }

    public function show(Chirp $chirp): Chirp
    {
        $chirp->author;

        return $chirp;
    }
}
