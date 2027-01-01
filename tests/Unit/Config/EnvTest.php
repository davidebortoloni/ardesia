<?php

declare(strict_types=1);

namespace Ardesia\Tests\Unit\Config;

use Ardesia\Config\ConfigException;
use Ardesia\Config\Env;
use Ardesia\Config\EnvFile;
use Ardesia\Foundation\Environment;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EnvTest extends TestCase
{
    #[Test]
    public function it_reads_the_env_file_format(): void
    {
        $values = EnvFile::parse(<<<'ENV'
            # a comment
            APP_NAME="My app" # trailing comment
            PLAIN=hello world
            HASH=abc#def
            SPACED = value # note
            SINGLE='${APP_NAME} stays'
            REFERENCE="${APP_NAME} v2"
            MULTI="line\nbreak"
            EMPTY=
            export EXPORTED=yes
            ENV);

        self::assertSame([
            'APP_NAME' => 'My app',
            'PLAIN' => 'hello world',
            'HASH' => 'abc#def',
            'SPACED' => 'value',
            'SINGLE' => '${APP_NAME} stays',
            'REFERENCE' => 'My app v2',
            'MULTI' => "line\nbreak",
            'EMPTY' => '',
            'EXPORTED' => 'yes',
        ], $values);
    }

    #[Test]
    public function getters_return_typed_values(): void
    {
        $env = new Env(['PORT' => '8080', 'DEBUG' => 'true', 'RATE' => '0.5', 'HOSTS' => 'a.test, b.test', 'APP_ENV' => 'production']);

        self::assertSame(8080, $env->int('PORT', 80));
        self::assertTrue($env->bool('DEBUG', false));
        self::assertSame(0.5, $env->float('RATE', 1.0));
        self::assertSame(['a.test', 'b.test'], $env->list('HOSTS'));
        self::assertSame(Environment::Production, $env->enum('APP_ENV', Environment::Local));
        self::assertSame('fallback', $env->string('MISSING', 'fallback'));
        self::assertNull($env->string('MISSING'));
    }

    #[Test]
    public function a_wrong_value_is_an_error_and_never_a_silent_default(): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('[PORT] must be a whole number');

        new Env(['PORT' => 'eighty'])->int('PORT', 80);
    }

    #[Test]
    public function required_values_must_be_present(): void
    {
        $this->expectException(ConfigException::class);

        new Env(['APP_KEY' => ''])->required('APP_KEY');
    }
}
