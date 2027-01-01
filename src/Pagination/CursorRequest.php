<?php

declare(strict_types=1);

namespace Ardesia\Pagination;

use Ardesia\Container\Container;
use Ardesia\Http\FromRequest;
use Ardesia\Http\HttpException;
use Ardesia\Http\Request;

final readonly class CursorRequest implements FromRequest
{
    /** @param array<array-key, mixed> $query */
    public function __construct(
        public ?string $cursor = null,
        public int $size = 15,
        public string $url = '/',
        private array $query = [],
    ) {
    }

    public static function fromRequest(Request $request, Container $container): static
    {
        $query = $request->query->all();
        unset($query['cursor']);

        return new self($request->query->string('cursor'), url: $request->url(), query: $query);
    }

    /** @param int<1, max> $size */
    public function size(int $size): self
    {
        return clone($this, ['size' => $size]);
    }

    /** @return list<scalar>|null where the previous page ended */
    public function values(int $count): ?array
    {
        if ($this->cursor === null || $this->cursor === '') {
            return null;
        }

        $values = json_decode(base64_decode(strtr($this->cursor, '-_', '+/'), true) ?: '', true);

        if (! is_array($values) || count($values) !== $count || ! array_all($values, static fn (mixed $value): bool => is_scalar($value))) {
            throw new HttpException(400, 'The cursor is not valid.');
        }

        /** @var list<scalar> */
        return array_values($values);
    }

    /** @param list<mixed> $values */
    public function urlAfter(array $values): string
    {
        $cursor = rtrim(strtr(base64_encode(json_encode($values, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');

        return $this->url.'?'.http_build_query([...$this->query, 'cursor' => $cursor]);
    }
}
