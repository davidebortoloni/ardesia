<?php

declare(strict_types=1);

namespace Ardesia\Tests\Feature\Files;

use Ardesia\Files\FileNotFound;
use Ardesia\Files\S3Config;
use Ardesia\Files\S3Disk;
use Ardesia\Files\S3Signature;
use Ardesia\HttpClient\FakeTransport;
use Ardesia\HttpClient\HttpClient;
use Ardesia\HttpClient\IncomingResponse;
use Ardesia\HttpClient\OutgoingRequest;
use Ardesia\Support\Clock;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The expected signatures come from a separate implementation of the algorithm,
 * which gives the results published in Amazon's examples. With S3_ENDPOINT, S3_BUCKET,
 * S3_KEY and S3_SECRET the disk also runs against a real server.
 */
final class S3DiskTest extends TestCase
{
    #[After]
    protected function stop(): void
    {
        Clock::unfreeze();
    }

    private function signature(): S3Signature
    {
        Clock::freeze('2013-05-24 00:00:00');

        return new S3Signature(new S3Config('shop', 'shop-key', 'shop-secret'));
    }

    #[Test]
    public function requests_are_signed(): void
    {
        $headers = $this->signature()->headers('GET', 'https://shop.s3.us-east-1.amazonaws.com/test.txt', [], ['Range' => 'bytes=0-9'], hash('sha256', ''));

        self::assertStringEndsWith('Signature=14999e1889767aeaab78862dd89c416d34cb4622e7d201fdbca71c2388828c8a', $headers['authorization'] ?? '');
    }

    #[Test]
    public function temporary_addresses_are_signed(): void
    {
        $url = $this->signature()->url('https://shop.s3.us-east-1.amazonaws.com/test.txt', 86400);

        self::assertStringEndsWith('X-Amz-Signature=f2ea1a056a1f4ff5d806d4a5b0232a9024000c9901f693daddedfedfd79fa535', $url);
    }

    #[Test]
    public function a_long_list_is_read_to_the_end(): void
    {
        $page = static fn (string $key, string $token): string => "<ListBucketResult xmlns=\"http://s3.amazonaws.com/doc/2006-03-01/\"><Contents><Key>{$key}</Key></Contents><NextContinuationToken>{$token}</NextContinuationToken></ListBucketResult>";
        $transport = new FakeTransport([
            '*continuation-token=next*' => new IncomingResponse(200, $page('a/2.txt', '')),
            '*list-type=2*' => new IncomingResponse(200, $page('a/1.txt', 'next')),
        ]);
        $disk = new S3Disk(new S3Config('shop', 'key', 'secret', 'eu-south-1'), new HttpClient($transport));

        self::assertSame(['a/1.txt', 'a/2.txt'], $disk->list('a'));
        self::assertStringStartsWith('https://shop.s3.eu-south-1.amazonaws.com/?delimiter=%2F&list-type=2&prefix=a%2F', $transport->sent[0]->url);
    }

    #[Test]
    public function the_type_comes_from_the_name_or_the_content(): void
    {
        $types = [];
        $transport = new FakeTransport(['*' => static function (OutgoingRequest $request) use (&$types): IncomingResponse {
            $types[] = $request->headers->get('Content-Type');

            return new IncomingResponse(200);
        }]);
        $disk = new S3Disk(new S3Config('shop', 'key', 'secret'), new HttpClient($transport));
        $disk->write('site.css', 'body{}');
        $disk->write('image', "\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\0\1\0\0\0\1\x08\6\0\0\0");

        self::assertSame(['text/css', 'image/png'], $types);
    }

    #[Test]
    public function it_works_with_a_real_server(): void
    {
        $endpoint = getenv('S3_ENDPOINT') ?: self::markTestSkipped('Needs S3_ENDPOINT, S3_BUCKET, S3_KEY and S3_SECRET.');
        $http = new HttpClient();
        $disk = new S3Disk(new S3Config((string) getenv('S3_BUCKET'), (string) getenv('S3_KEY'), (string) getenv('S3_SECRET'), endpoint: $endpoint, bucketInPath: true), $http);
        $folder = 'ardesia-'.bin2hex(random_bytes(4));
        $large = tmpfile();
        self::assertIsResource($large);
        fwrite($large, str_repeat('0123456789', 200_000));
        rewind($large);

        $disk->write("{$folder}/città 1+2.txt", 'ciao');
        $disk->write("{$folder}/sub/large.bin", $large);
        self::assertSame('ciao', $disk->read("{$folder}/città 1+2.txt"));
        self::assertSame([2_000_000, 2_000_000], [$disk->size("{$folder}/sub/large.bin"), strlen((string) stream_get_contents($disk->stream("{$folder}/sub/large.bin")))]);
        self::assertSame(["{$folder}/città 1+2.txt"], $disk->list($folder));
        $disk->move("{$folder}/città 1+2.txt", "{$folder}/sub/b.txt");
        self::assertSame(["{$folder}/sub/b.txt", "{$folder}/sub/large.bin"], $disk->list($folder, deep: true));
        self::assertSame('ciao', $http->get($disk->temporaryUrl("{$folder}/sub/b.txt", 60))->body);
        self::assertSame(403, $http->get($disk->temporaryUrl("{$folder}/sub/b.txt", 60).'0')->status);

        $disk->delete("{$folder}/sub/b.txt");
        $disk->delete("{$folder}/sub/large.bin");
        self::assertFalse($disk->exists("{$folder}/sub/b.txt"));
        $this->expectException(FileNotFound::class);
        $disk->read("{$folder}/sub/b.txt");
    }
}
