<?php

declare(strict_types=1);

namespace Ardesia\Database\Migrations;

use Ardesia\Database\Schema\Schema;

/**
 * One step in the history of the database. A migration file returns one of these.
 */
interface Migration
{
    public function up(Schema $schema): void;

    public function down(Schema $schema): void;
}
