<?php

declare(strict_types=1);

namespace Ardesia\Console\Commands;

/** The files the "make" command can write. */
enum Template: string
{
    case Model = 'model';
    case Controller = 'controller';
    case Migration = 'migration';
    case Request = 'request';
    case Middleware = 'middleware';
    case Command = 'command';
    case Event = 'event';
    case Listener = 'listener';
    case Job = 'job';
    case Mail = 'mail';
    case Policy = 'policy';
    case Seeder = 'seeder';
    case Factory = 'factory';
    case Test = 'test';
    case View = 'view';
    case Component = 'component';

    /** @return list<string> */
    public function folders(): array
    {
        return match ($this) {
            self::Model => ['app', 'Models'],
            self::Controller => ['app', 'Controllers'],
            self::Request => ['app', 'Requests'],
            self::Middleware => ['app', 'Middleware'],
            self::Command => ['app', 'Commands'],
            self::Event => ['app', 'Events'],
            self::Listener => ['app', 'Listeners'],
            self::Job => ['app', 'Jobs'],
            self::Mail => ['app', 'Mail'],
            self::Policy => ['app', 'Policies'],
            self::Migration => ['database', 'migrations'],
            self::Seeder => ['database', 'seeders'],
            self::Factory => ['database', 'factories'],
            self::Test => ['tests', 'Feature'],
            self::View => ['views'],
            self::Component => ['views', 'components'],
        };
    }
}
