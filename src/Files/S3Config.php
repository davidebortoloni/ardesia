<?php

declare(strict_types=1);

namespace Ardesia\Files;

use SensitiveParameter;

/** A bucket on Amazon S3, or on any service that speaks its language. */
final readonly class S3Config
{
    public function __construct(
        public string $bucket,
        public string $key,
        #[SensitiveParameter]
        public string $secret,
        public string $region = 'us-east-1',
        /** For other services, as https://s3.example.com. */
        public ?string $endpoint = null,
        /** The public address of the files, such as a CDN. */
        public ?string $url = null,
        /** Put the bucket in the path instead of in the host, as MinIO wants. */
        public bool $bucketInPath = false,
    ) {
    }

    public function baseUrl(): string
    {
        $endpoint = rtrim($this->endpoint ?? "https://s3.{$this->region}.amazonaws.com", '/');

        return $this->bucketInPath ? "{$endpoint}/{$this->bucket}" : str_replace('://', "://{$this->bucket}.", $endpoint);
    }
}
