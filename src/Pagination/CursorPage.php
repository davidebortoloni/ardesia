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
    public ?string $nextUrl;

    /**
     * @param list<T> $items
     * @param list<mixed>|null $next the values that the next page starts after
     */
    public function __construct(public array $items, private CursorRequest $request, private ?array $next = null)
    {
        $this->nextUrl = $next === null ? null : $request->urlAfter($next);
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
        return new self(array_map($callback, $this->items), $this->request, $this->next);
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
