<?php

declare(strict_types=1);

use Ardesia\Database\Migrations\Migration;
use Ardesia\Database\Schema\Schema;
use Ardesia\Database\Schema\Table;

/** For the drivers called "database" in .env. Remove the tables you do not use. */
return new class implements Migration {
    public function up(Schema $schema): void
    {
        $schema->create('jobs', static function (Table $table): void {
            $table->id();
            $table->string('queue');
            $table->longText('payload');
            $table->integer('attempts');
            $table->bigInteger('available_at');
            $table->bigInteger('created_at');
            $table->index(['queue', 'available_at']);
        });
        $schema->create('failed_jobs', static function (Table $table): void {
            $table->id();
            $table->string('queue');
            $table->longText('payload');
            $table->longText('error');
            $table->dateTime('failed_at');
        });
        $schema->create('sessions', static function (Table $table): void {
            $table->char('id', 64)->primary();
            $table->longText('data');
            $table->dateTime('expires_at')->index();
        });
        $schema->create('cache', static function (Table $table): void {
            $table->string('key')->primary();
            $table->longText('value');
            $table->bigInteger('expires_at')->nullable();
        });
    }

    public function down(Schema $schema): void
    {
        foreach (['cache', 'sessions', 'failed_jobs', 'jobs'] as $table) {
            $schema->drop($table);
        }
    }
};
