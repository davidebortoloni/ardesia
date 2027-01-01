<?php

declare(strict_types=1);

namespace Ardesia\Console\Commands;

use Ardesia\Console\Command;
use Ardesia\Console\Output;
use Ardesia\View\TemplateError;
use Ardesia\View\Templates;

/**
 * Good in a deploy: the first visitors find the views ready, the server needs
 * no permission to write, and a mistake in a template stops the release.
 */
#[Command('views:compile', 'Check every view and prepare it')]
final readonly class CompileViews
{
    public function __invoke(Templates $templates, Output $output): int
    {
        $names = $templates->names();
        $mistakes = 0;

        foreach ($names as $name) {
            try {
                $templates->get($name);
            } catch (TemplateError $error) {
                $mistakes++;
                $output->error("{$error->getFile()}:{$error->getLine()} {$error->getMessage()}");
            }
        }

        if ($mistakes > 0) {
            return 1;
        }

        $output->success(count($names).' views are ready.');

        return 0;
    }
}
