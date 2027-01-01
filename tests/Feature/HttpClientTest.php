<?php

declare(strict_types=1);

namespace Ardesia\Tests\Feature;

use Ardesia\Http\Method;
use Ardesia\HttpClient\FakeTransport;
use Ardesia\HttpClient\HttpClient;
use Ardesia\HttpClient\HttpClientException;
use Ardesia\HttpClient\IncomingResponse;
use Ardesia\HttpClient\OutgoingRequest;
use Ardesia\Tests\Support\BackgroundServer;
use Ardesia\Tests\Support\TemporaryFolder;
use LogicException;
use PHPUnit\Framework\Attributes\AfterClass;
use PHPUnit\Framework\Attributes\BeforeClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class HttpClientTest extends TestCase
{
    private static BackgroundServer $server;

    private static BackgroundServer $other;

    #[BeforeClass]
    public static function startServer(): void
    {
        $command = [PHP_BINARY, '-S', '127.0.0.1:{port}', __DIR__.'/../Support/http-server.php'];
        self::$server = new BackgroundServer($command);
        self::$other = new BackgroundServer($command);
    }

    #[AfterClass]
    public static function stopServer(): void
    {
        self::$server->stop();
        self::$other->stop();
    }

    private function client(): HttpClient
    {
        return new HttpClient()->baseUrl('http://127.0.0.1:'.self::$server->port);
    }

    #[Test]
    public function it_sends_queries_json_and_forms(): void
    {
        $client = $this->client()->withToken('abc');

        self::assertSame(['q' => 'città nuova'], $client->get('/echo', ['q' => 'città nuova'])->json('query'));
        $json = $client->post('/echo', ['price' => 1.0]);
        self::assertSame(['POST', '{"price":1.0}', 'application/json', 'Bearer abc'], [$json->json('method'), $json->json('body'), $json->json('type'), $json->json('authorization')]);
        self::assertSame(['name' => 'Anna'], $client->form('/echo', ['name' => 'Anna'])->json('form'));
        self::assertSame('DELETE', $client->delete('/echo')->json('method'));
        self::assertSame(['one', 'two'], $client->get('/echo')->headers->all()['x-twice']);
        self::assertSame(['moved' => '1'], $client->get('/redirect')->json('query'));
    }

    #[Test]
    public function many_requests_take_the_time_of_one(): void
    {
        $client = $this->client();
        $start = microtime(true);
        $answers = $client->all([
            'here' => $client->request(Method::Get, '/slow'),
            'there' => $client->request(Method::Get, 'http://127.0.0.1:'.self::$other->port.'/slow'),
        ]);

        self::assertLessThan(0.75, microtime(true) - $start);
        self::assertSame(['here', 'there'], array_keys($answers));
        self::assertContainsOnlyInstancesOf(IncomingResponse::class, $answers);
    }

    #[Test]
    public function errors_are_answers_until_asked_otherwise(): void
    {
        $answer = $this->client()->get('/busy');
        self::assertSame(503, $answer->status);

        try {
            $answer->throw();
            self::fail('Nothing was thrown.');
        } catch (HttpClientException $exception) {
            self::assertSame($answer, $exception->response);
        }

        $this->expectException(HttpClientException::class);
        $this->client()->timeout(0.1)->get('/slow');
    }

    #[Test]
    public function files_are_saved_piece_by_piece(): void
    {
        $folder = new TemporaryFolder();
        $this->client()->download('/file', $folder->path.'/digits');

        self::assertSame(10_000, filesize($folder->path.'/digits'));
        $folder->delete();
    }

    #[Test]
    public function other_protocols_are_refused(): void
    {
        $this->expectException(HttpClientException::class);
        new HttpClient()->get('file:///etc/hostname');
    }

    #[Test]
    public function tests_prepare_the_answers(): void
    {
        $tries = 0;
        $fake = new FakeTransport([
            'api.test/users/*' => ['name' => 'Anna'],
            'https://api.test/busy' => function (OutgoingRequest $request) use (&$tries): IncomingResponse {
                return new IncomingResponse(++$tries < 3 ? 503 : 200);
            },
        ]);
        $client = new HttpClient($fake)->baseUrl('https://api.test');

        self::assertSame('Anna', $client->get('/users/1')->json('name'));
        self::assertSame(200, $client->retry(3, 1)->get('/busy')->status);
        self::assertCount(4, $fake->sent);
        $this->expectException(LogicException::class);
        $client->get('/unexpected');
    }
}
