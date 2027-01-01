<?php

declare(strict_types=1);

// The official mix of requests: half the latest feed, 30% other pages, 20% single chirps.
$base = ($argv[1] ?? 'http://127.0.0.1:8107').'/api/v1/chirps';

for ($i = 0; $i < 100; $i++) {
    echo str_repeat($base."\n", 5), "{$base}?page=2\n{$base}?page=2\n{$base}?page=1\n";

    // Four single reads out of five ask one of the 20 newest chirps, the fifth one of the 100 newest.
    foreach ([2 * $i, 2 * $i + 1] as $n) {
        echo $base, '/', 200 - ($n % 5 < 4 ? $n % 20 : $n % 100), "\n";
    }
}
