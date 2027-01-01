<?php

declare(strict_types=1);

namespace Ardesia\HttpClient;

use Closure;
use LogicException;

/**
 * Answers without leaving the computer, and remembers what was asked. A
 * request that no answer was prepared for is an error: a test never reaches
 * the real server by mistake.
 */
final class FakeTransport implements Transport
{
    /** @var list<OutgoingRequest> */
    public private(set) array $sent = [];

    /** @param array<string, IncomingResponse|HttpClientException|array<array-key, mixed>|(Closure(OutgoingRequest): IncomingResponse)> $answers by address, where * stands for anything; an array becomes JSON */
    public function __construct(private readonly array $answers)
    {
    }

    public function send(array $requests): array
    {
        return array_map($this->answer(...), $requests);
    }

    private function answer(OutgoingRequest $request): IncomingResponse|HttpClientException
    {
        $this->sent[] = $request;

        foreach ($this->answers as $pattern => $answer) {
            if (fnmatch($pattern, $request->url) || fnmatch($pattern, (string) preg_replace('#^https?://#', '', $request->url))) {
                return match (true) {
                    $answer instanceof Closure => $answer($request),
                    is_array($answer) => new IncomingResponse(200, json_encode($answer, JSON_THROW_ON_ERROR)),
                    default => $answer,
                };
            }
        }

        throw new LogicException("No answer was prepared for [{$request->method->value} {$request->url}].");
    }
}
