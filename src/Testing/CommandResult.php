<?php

declare(strict_types=1);

namespace Ardesia\Testing;

use PHPUnit\Framework\Assert;

final readonly class CommandResult
{
    public function __construct(public int $exitCode, public string $output)
    {
    }

    public function assertOk(): self
    {
        Assert::assertSame(0, $this->exitCode, "The command failed: {$this->output}");

        return $this;
    }

    public function assertFailed(): self
    {
        Assert::assertNotSame(0, $this->exitCode, "The command did not fail: {$this->output}");

        return $this;
    }

    public function assertSee(string $text): self
    {
        Assert::assertStringContainsString($text, $this->output);

        return $this;
    }
}
