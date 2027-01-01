<?php

declare(strict_types=1);

namespace Ardesia\Database;

use PDOException;
use RuntimeException;

/**
 * Carries the SQL but not the bound values, which can be personal data.
 */
final class QueryException extends RuntimeException
{
    public readonly string $sqlState;

    public function __construct(public readonly string $sql, PDOException $previous)
    {
        $this->sqlState = is_string($previous->errorInfo[0] ?? null) ? $previous->errorInfo[0] : (string) $previous->getCode();

        parent::__construct("{$previous->getMessage()} (SQL: {$sql})", 0, $previous);
    }

    public function isUniqueViolation(): bool
    {
        return $this->sqlState === '23505' || in_array($this->driverCode(), [1062, 2067, 1555], true)
            || ($this->sqlState === '23000' && str_contains($this->getMessage(), 'UNIQUE constraint failed'));
    }

    /** Two transactions blocked each other: trying again is the right answer. */
    public function isDeadlock(): bool
    {
        return in_array($this->sqlState, ['40001', '40P01'], true) || $this->driverCode() === 1205;
    }

    public function isLostConnection(): bool
    {
        return in_array($this->driverCode(), [2006, 2013, 4031], true)
            || in_array($this->sqlState, ['08006', '08003', '57P01'], true)
            || str_contains($this->getMessage(), 'server closed the connection');
    }

    private function driverCode(): int
    {
        $previous = $this->getPrevious();
        $code = $previous instanceof PDOException ? ($previous->errorInfo[1] ?? 0) : 0;

        return is_int($code) ? $code : 0;
    }
}
