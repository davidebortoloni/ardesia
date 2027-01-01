<?php

declare(strict_types=1);

namespace Ardesia\Pagination;

use ArrayIterator;
use Closure;
use Countable;
use IteratorAggregate;
use JsonSerializable;
use Traversable;

/**
 * One page of results, with its total and the links to the others.
 *
 * @template T
 *
 * @implements IteratorAggregate<int, T>
 */
final readonly class Page implements Countable, IteratorAggregate, JsonSerializable
{
    /** Pages shown on each side of the current one. */
    private const int WINDOW = 3;

    public int $lastPage;

    /** @param list<T> $items */
    public function __construct(public array $items, public int $total, private PageRequest $request)
    {
        $this->lastPage = max((int) ceil($total / $request->size), 1);
    }

    /**
     * @template TResult
     *
     * @param Closure(T): TResult $callback
     *
     * @return self<TResult>
     */
    public function map(Closure $callback): self
    {
        return new self(array_map($callback, $this->items), $this->total, $this->request);
    }

    public function number(): int
    {
        return $this->request->number;
    }

    public function previousUrl(): ?string
    {
        return $this->url($this->request->number - 1);
    }

    public function nextUrl(): ?string
    {
        return $this->url($this->request->number + 1);
    }

    /** @return list<array{url: string|null, label: string, page: int|null, active: bool}> */
    public function links(): array
    {
        $current = $this->request->number;
        $links = [$this->link($current - 1, '&laquo; Previous')];
        $previous = 0;

        for ($page = 1; $page <= $this->lastPage; $page++) {
            $near = abs($page - $current) <= self::WINDOW;

            if (! $near && $page > 2 && $page < $this->lastPage - 1) {
                // Jump over the pages that are far from everything.
                $page = $page < $current ? max($current - self::WINDOW, 3) - 1 : $this->lastPage - 2;

                continue;
            }

            if ($page > $previous + 1) {
                $links[] = ['url' => null, 'label' => '...', 'page' => null, 'active' => false];
            }

            $links[] = $this->link($page, (string) $page);
            $previous = $page;
        }

        $links[] = $this->link($current + 1, 'Next &raquo;');

        return $links;
    }

    public function count(): int
    {
        return count($this->items);
    }

    /** @return ArrayIterator<int, T> */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->items);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        $from = $this->items === [] ? null : $this->request->offset() + 1;

        return [
            'current_page' => $this->request->number,
            'data' => $this->items,
            'first_page_url' => $this->request->urlFor(1),
            'from' => $from,
            'last_page' => $this->lastPage,
            'last_page_url' => $this->request->urlFor($this->lastPage),
            'links' => $this->links(),
            'next_page_url' => $this->nextUrl(),
            'path' => $this->request->url,
            'per_page' => $this->request->size,
            'prev_page_url' => $this->previousUrl(),
            'to' => $from === null ? null : $from + count($this->items) - 1,
            'total' => $this->total,
        ];
    }

    private function url(int $page): ?string
    {
        return $page >= 1 && $page <= $this->lastPage ? $this->request->urlFor($page) : null;
    }

    /** @return array{url: string|null, label: string, page: int|null, active: bool} */
    private function link(int $page, string $label): array
    {
        $url = $this->url($page);

        return ['url' => $url, 'label' => $label, 'page' => $url === null ? null : $page, 'active' => $label === (string) $this->request->number];
    }
}
