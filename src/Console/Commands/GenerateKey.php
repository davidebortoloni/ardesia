<?php

declare(strict_types=1);

namespace Ardesia\Console\Commands;

use Ardesia\Console\Command;
use Ardesia\Console\ConsoleException;
use Ardesia\Console\Option;
use Ardesia\Console\Output;
use Ardesia\Foundation\AppConfig;
use Ardesia\Foundation\Paths;

#[Command('key:generate', 'Write a new secret key in .env')]
final readonly class GenerateKey
{
    public function __invoke(
        Output $output,
        Paths $paths,
        AppConfig $config,
        #[Option('Replace the key that is already there: old sessions and encrypted data are lost')] bool $force = false,
    ): void {
        if ($config->key !== '' && ! $force) {
            throw new ConsoleException('There is already a key. Replacing it makes sessions and encrypted data unreadable: use --force if that is what you want.');
        }

        $file = $paths->to('.env');
        $content = is_file($file) ? (string) file_get_contents($file) : '';
        $line = 'APP_KEY=base64:'.base64_encode(random_bytes(32));
        $updated = preg_replace('/^APP_KEY=.*$/m', $line, $content, 1, $count);

        file_put_contents($file, $count === 1 ? (string) $updated : rtrim($content)."\n{$line}\n");
        $output->success('The key is in .env. Do not share it and do not commit it.');
    }
}
