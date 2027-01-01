<?php

declare(strict_types=1);

namespace Ardesia\HttpClient;

/** Carries requests to other servers. Tests replace it with FakeTransport. */
interface Transport
{
    /**
     * Send all of them at the same time.
     *
     * @template TKey of array-key
     *
     * @param array<TKey, OutgoingRequest> $requests
     *
     * @return array<TKey, IncomingResponse|HttpClientException> an exception where no answer arrived
     */
    public function send(array $requests): array;
}
