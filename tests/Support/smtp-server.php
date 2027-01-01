<?php

// A mail server that writes down the conversation: port, transcript, certificate (optional).

declare(strict_types=1);

[, $port, $transcript] = $argv;
$context = stream_context_create(isset($argv[3]) ? ['ssl' => ['local_cert' => $argv[3]]] : []);
$server = stream_socket_server("tcp://127.0.0.1:{$port}", context: $context);

while ($client = @stream_socket_accept($server, 30)) {
    $inMessage = false;
    fwrite($client, "220 test ready\r\n");

    while (($line = fgets($client)) !== false) {
        file_put_contents($transcript, $line, FILE_APPEND);
        $line = rtrim($line, "\r\n");

        if ($inMessage) {
            if ($line === '.') {
                $inMessage = false;
                fwrite($client, "250 queued\r\n");
            }

            continue;
        }

        $word = strtoupper((string) strtok($line, ' :'));
        $inMessage = $word === 'DATA';
        fwrite($client, match (true) {
            $word === 'EHLO' => "250-test\r\n250-AUTH LOGIN PLAIN\r\n250 STARTTLS\r\n",
            $word === 'AUTH' => "235 welcome\r\n",
            $word === 'DATA' => "354 go on\r\n",
            $word === 'STARTTLS' => "220 go on\r\n",
            $word === 'QUIT' => "221 bye\r\n",
            str_contains($line, 'nobody@') => "550 no such user\r\n",
            default => "250 ok\r\n",
        });

        if ($word === 'STARTTLS') {
            stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER);
        }

        if ($word === 'QUIT') {
            break;
        }
    }

    fclose($client);
}
