<?php

declare(strict_types=1);

namespace Ardesia\HttpClient;

use Ardesia\Http\Headers;
use Ardesia\Http\Method;
use CurlHandle;
use CurlMultiHandle;
use LogicException;

/** Keeps its connections open, so that the next request to the same server is faster. */
final class CurlTransport implements Transport
{
    private ?CurlMultiHandle $multi = null;

    public function send(array $requests): array
    {
        $this->multi ??= curl_multi_init();
        $handles = $headers = $files = $results = [];

        foreach ($requests as $key => $request) {
            $headers[$key] = new Headers();
            $files[$key] = $request->saveTo === null ? null : (fopen($request->saveTo, 'w') ?: throw new LogicException("The file [{$request->saveTo}] cannot be written."));
            $handles[$key] = $this->handle($request, $headers[$key], $files[$key]);
            curl_multi_add_handle($this->multi, $handles[$key]);
        }

        do {
            $status = curl_multi_exec($this->multi, $running);
            $running > 0 && curl_multi_select($this->multi, 1.0);
        } while ($running > 0 && $status === CURLM_OK);

        $codes = [];

        while (($info = curl_multi_info_read($this->multi)) !== false) {
            $codes[(string) array_search($info['handle'], $handles, true)] = is_int($info['result']) ? $info['result'] : CURLE_OK;
        }

        foreach ($handles as $key => $handle) {
            $code = $codes[(string) $key] ?? CURLE_COULDNT_CONNECT;
            $results[$key] = $code === CURLE_OK
                ? new IncomingResponse((int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE), $files[$key] === null ? (string) curl_multi_getcontent($handle) : '', $headers[$key])
                : new HttpClientException('No answer from ['.parse_url($requests[$key]->url, PHP_URL_HOST).']: '.(curl_error($handle) ?: curl_strerror($code)));
            curl_multi_remove_handle($this->multi, $handle);
            $files[$key] === null || fclose($files[$key]);
        }

        return $results;
    }

    /** @param resource|null $file */
    private function handle(OutgoingRequest $request, Headers $headers, mixed $file): CurlHandle
    {
        $lines = [];

        foreach ($request->headers->all() as $name => $values) {
            foreach ($values as $value) {
                $lines[] = "{$name}: {$value}";
            }
        }

        $handle = curl_init();
        curl_setopt_array($handle, [
            CURLOPT_URL => $request->url === '' ? throw new LogicException('The request has no address.') : $request->url,
            CURLOPT_CUSTOMREQUEST => $request->method->value,
            CURLOPT_HTTPHEADER => [...$lines, 'Expect:'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT_MS => (int) ($request->timeout * 1000),
            CURLOPT_CONNECTTIMEOUT_MS => (int) ($request->connectTimeout * 1000),
            CURLOPT_NOSIGNAL => true,
            CURLOPT_ENCODING => '',
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            // An address that comes from somebody else must not read files or talk to other services.
            CURLOPT_PROTOCOLS_STR => 'http,https',
            CURLOPT_REDIR_PROTOCOLS_STR => 'http,https',
            CURLOPT_HEADERFUNCTION => static function (CurlHandle $handle, string $line) use ($headers): int {
                if (str_starts_with($line, 'HTTP/')) {
                    // After a redirect only the headers of the last answer count.
                    array_map($headers->remove(...), array_keys($headers->all()));
                } elseif (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $headers->add(trim($name), trim($value));
                }

                return strlen($line);
            },
        ]);

        if ($file !== null) {
            curl_setopt($handle, CURLOPT_FILE, $file);
        }

        if (is_resource($request->body)) {
            curl_setopt_array($handle, [CURLOPT_UPLOAD => true, CURLOPT_INFILE => $request->body, CURLOPT_INFILESIZE => fstat($request->body)['size'] ?? -1]);
        } elseif (is_string($request->body) && $request->body !== '') {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $request->body);
        } elseif ($request->method === Method::Head) {
            curl_setopt($handle, CURLOPT_NOBODY, true);
        } elseif ($request->method !== Method::Get) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, '');
        }

        return $handle;
    }
}
