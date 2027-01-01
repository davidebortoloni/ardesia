<?php

declare(strict_types=1);

namespace Ardesia\Tests\Support;

use RuntimeException;

/** A program that listens on a free port for as long as a test needs it. */
final class BackgroundServer
{
    /** @var resource */
    private mixed $process;

    public readonly int $port;

    /** @param list<string> $command with {port} where the port goes */
    public function __construct(array $command)
    {
        $probe = stream_socket_server('tcp://127.0.0.1:0') ?: throw new RuntimeException('No port is free.');
        $this->port = (int) substr((string) strrchr((string) stream_socket_get_name($probe, false), ':'), 1);
        fclose($probe);
        $process = proc_open(str_replace('{port}', (string) $this->port, $command), [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes);
        $this->process = $process ?: throw new RuntimeException('The server does not start.');

        for ($try = 0; $try < 200; $try++) {
            $socket = @stream_socket_client("tcp://127.0.0.1:{$this->port}", timeout: 1);

            if ($socket !== false) {
                fclose($socket);

                return;
            }

            usleep(20_000);
        }

        throw new RuntimeException('The server does not answer.');
    }

    public function stop(): void
    {
        proc_terminate($this->process, 9);
        proc_close($this->process);
    }
}
