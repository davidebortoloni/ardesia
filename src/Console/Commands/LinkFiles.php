<?php

declare(strict_types=1);

namespace Ardesia\Console\Commands;

use Ardesia\Console\Command;
use Ardesia\Console\ConsoleException;
use Ardesia\Console\Output;
use Ardesia\Foundation\Paths;

#[Command('files:link', 'Let the web server show the files of the public disk')]
final readonly class LinkFiles
{
    public function __invoke(Output $output, Paths $paths): void
    {
        $link = $paths->to('public/files');
        $target = $paths->storage('files/public');

        if (is_link($link) || file_exists($link)) {
            is_link($link) && realpath($link) === realpath($target) || throw new ConsoleException('public/files already exists, and is something else: move it away first.');
            $output->success('public/files is already linked.');

            return;
        }

        is_dir($target) || mkdir($target, 0755, true);

        // A relative link still works after the application is moved or deployed elsewhere.
        $relative = '../'.ltrim(str_replace('\\', '/', substr($target, strlen($paths->base))), '/');

        if (! @symlink($relative, $link)) {
            throw new ConsoleException("The link public/files cannot be created: make it by hand, to {$relative}.");
        }

        $output->success('public/files now shows storage/files/public.');
    }
}
