<?php

declare(strict_types=1);

namespace Ardesia\Pagination;

use Ardesia\Container\Container;
use Ardesia\Http\FromRequest;
use Ardesia\Http\Request;

/**
 * Which page the client asked for. Type it in a controller to receive it.
 */
final readonly class PageRequest implements FromRequest
{
    /** @param array<array-key, mixed> $query the other parameters, kept in the links */
    public function __construct(
        public int $number = 1,
        public int $size = 15,
        public string $url = '/',
        private array $query = [],
    ) {
    }

    public static function fromRequest(Request $request, Container $container): static
    {
        $query = $request->query->all();
        unset($query['page']);

        return new self(max($request->query->int('page', 1), 1), url: $request->url(), query: $query);
    }

    /** @param int<1, max> $size */
    public function size(int $size): self
    {
        return clone($this, ['size' => $size]);
    }

    public function offset(): int
    {
        return ($this->number - 1) * $this->size;
    }

    public function urlFor(int $page): string
    {
        return $this->url.'?'.($this->query === [] ? '' : http_build_query($this->query).'&').'page='.$page;
    }
}
