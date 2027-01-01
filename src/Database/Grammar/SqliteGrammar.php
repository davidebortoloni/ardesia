<?php

declare(strict_types=1);

namespace Ardesia\Database\Grammar;

use Ardesia\Database\Query\Lock;

final class SqliteGrammar extends Grammar
{
    /** Readers do not block the writer, and a busy file is waited for instead of failing. */
    public function connectionSetup(): array
    {
        return ['PRAGMA foreign_keys = ON', 'PRAGMA busy_timeout = 5000', 'PRAGMA journal_mode = WAL', 'PRAGMA synchronous = NORMAL'];
    }

    /** Ask for the write lock at once: asking halfway can fail without waiting. */
    public function beginTransaction(): string
    {
        return 'BEGIN IMMEDIATE';
    }

    public function random(): string
    {
        return 'random()';
    }

    protected function quote(string $name): string
    {
        return '"'.str_replace('"', '""', $name).'"';
    }

    protected function json(string $column, string $path): string
    {
        return "json_extract({$column}, '$.".implode('.', array_map(
            static fn (string $key): string => '"'.str_replace(['"', "'"], ['', "''"], $key).'"',
            explode('.', $path),
        ))."')";
    }

    protected function limit(?int $limit, ?int $offset): string
    {
        // SQLite has no offset without a limit.
        return parent::limit($limit ?? ($offset === null || $offset === 0 ? null : -1), $offset);
    }

    /** One writer at a time is already the rule here. */
    protected function lock(Lock $lock): string
    {
        return '';
    }

    protected function onConflict(array $uniqueBy, array $update): string
    {
        return ConflictClause::write($uniqueBy, $update, $this->name(...));
    }
}
