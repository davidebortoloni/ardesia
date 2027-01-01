<?php

declare(strict_types=1);

namespace Ardesia\HttpClient;

use RuntimeException;

/** No answer arrived, or the answer was an error. */
final class HttpClientException extends RuntimeException
{
    public function __construct(string $message, public readonly ?IncomingResponse $response = null)
    {
        parent::__construct($message);
    }
}
