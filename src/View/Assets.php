<?php

declare(strict_types=1);

namespace Ardesia\View;

use Ardesia\Foundation\Paths;
use Ardesia\Routing\UrlGenerator;

/**
 * The addresses of the files in public/. They carry a fingerprint of the
 * content, so browsers can keep a file for a year and still get the new one.
 */
final class Assets
{
    /** @var array<string, string> */
    private array $fingerprints = [];

    public function __construct(private readonly Paths $paths, private readonly UrlGenerator $urls, private readonly bool $watch = false)
    {
    }

    public function url(string $path): string
    {
        if ($this->watch) {
            $this->fingerprints = [];
        }

        $fingerprint = $this->fingerprints[$path] ??= $this->fingerprint($this->paths->to('public/'.ltrim($path, '/')));

        return $this->urls->to($path, $fingerprint === '' ? [] : ['v' => $fingerprint]);
    }

    private function fingerprint(string $file): string
    {
        return is_file($file) ? substr((string) hash_file('xxh128', $file), 0, 10) : '';
    }
}
