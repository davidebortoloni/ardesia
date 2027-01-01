<?php

declare(strict_types=1);

use Ardesia\Database\Migrations\Migration;
use Ardesia\Database\Schema\OnDelete;
use Ardesia\Database\Schema\Schema;
use Ardesia\Database\Schema\Table;

return new class implements Migration {
    public function up(Schema $schema): void
    {
        $schema->create('users', static function (Table $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
        });
        $schema->create('access_tokens', static function (Table $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained(onDelete: OnDelete::Cascade);
            $table->string('name');
            $table->string('hash')->unique();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('created_at');
        });
    }

    public function down(Schema $schema): void
    {
        $schema->drop('access_tokens');
        $schema->drop('users');
    }
};
