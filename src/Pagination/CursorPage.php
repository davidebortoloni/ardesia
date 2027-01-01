<?php

declare(strict_types=1);

namespace Ardesia\Pagination;

use Closure;
use JsonSerializable;

/**
 * One page of a long list, and where the next one starts.
 *
 * @template T
 */
final readonly class CursorPage implements JsonSerializable
{
    /** @var list<T> */
    public array $items;

    public ?string $nextUrl;

    /**
     * @param list<T> $items one more than the page holds, when there is a next page
     * @param list<string> $columns
     * @param (Closure(T, string): mixed)|null $read how to read a column from an item
     */
    public function __construct(array $items, private CursorRequest $request, array $columns, ?Closure $read = null)
    {
        $read ??= static fn (mixed $item, string $column): mixed => is_array($item) ? $item[$column] ?? null : null;
        $this->items = array_slice($items, 0, $request->size);
        $last = array_last($this->items);

        $this->nextUrl = count($items) > $request->size && $last !== null
            ? $request->urlAfter(array_map(static fn (string $column): mixed => $read($last, substr((string) strrchr('.'.$column, '.'), 1)), $columns))
            : null;
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'data' => $this->items,
            'path' => $this->request->url,
            'per_page' => $this->request->size,
            'next_page_url' => $this->nextUrl,
        ];
    }
}
