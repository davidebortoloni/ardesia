<?php

declare(strict_types=1);

namespace Ardesia\Testing;

use Ardesia\Auth\Authenticatable;
use Ardesia\Console\Output;
use Ardesia\Files\Files;
use Ardesia\Files\LocalDisk;
use Ardesia\Foundation\AppConfig;
use Ardesia\Foundation\Application;
use Ardesia\Foundation\Environment;
use Ardesia\Http\Method;
use Ardesia\HttpClient\FakeTransport;
use Ardesia\HttpClient\HttpClientException;
use Ardesia\HttpClient\IncomingResponse;
use Ardesia\HttpClient\OutgoingRequest;
use Ardesia\HttpClient\Transport;
use Ardesia\Mail\MemoryTransport;
use Ardesia\Mail\Message;
use Ardesia\Mail\Transport as MailTransport;
use Ardesia\Models\Model;
use Ardesia\Models\ModelQuery;
use Ardesia\Queue\Job;
use Ardesia\Queue\MemoryStore;
use Ardesia\Queue\QueueStore;
use Ardesia\Security\Hash;
use Ardesia\Support\Clock;
use Closure;
use FilesystemIterator;
use LogicException;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\TestCase as PHPUnitTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * The parent of the tests of an application: each one gets an application just
 * started, and a browser that talks to it.
 */
abstract class TestCase extends PHPUnitTestCase
{
    protected Application $app;

    protected Client $client;

    /** @var list<string> */
    private array $folders = [];

    /** The application under test, as bootstrap/app.php returns it. */
    abstract protected function application(): Application;

    #[Before(100)]
    protected function startApplication(): void
    {
        Fake::seed(crc32(static::class.'::'.$this->nameWithDataSet()));
        Hash::$cost = 4;
        $this->app = $this->application();
        $config = $this->app->container->make(AppConfig::class);

        // The tests empty the database they find: it must never be the real one.
        if ($config->environment !== Environment::Testing) {
            throw new LogicException('The tests run only with APP_ENV=testing. Set it in phpunit.xml.');
        }

        $this->client = new Client($this->app, $config->url);
    }

    #[After]
    protected function cleanUp(): void
    {
        Clock::unfreeze();

        foreach ($this->folders as $folder) {
            self::deleteFolder($folder);
        }
    }

    /** @param array<string, string> $headers */
    protected function get(string $url, array $headers = []): TestResponse
    {
        return $this->client->get($url, $headers);
    }

    /**
     * Submit a form.
     *
     * @param array<array-key, mixed> $form
     * @param array<string, string> $headers
     */
    protected function post(string $url, array $form = [], array $headers = []): TestResponse
    {
        return $this->client->post($url, $form, $headers);
    }

    /**
     * Call an API.
     *
     * @param array<array-key, mixed>|null $data
     * @param array<string, string> $headers
     */
    protected function json(Method $method, string $url, ?array $data = null, array $headers = []): TestResponse
    {
        return $this->client->json($method, $url, $data, $headers);
    }

    /** Be this user from now on. */
    protected function actingAs(Model&Authenticatable $user): static
    {
        $this->client->login($user);

        return $this;
    }

    /** Run a command as it is written in the terminal, as in command('db:seed --force'). */
    protected function command(string $line): CommandResult
    {
        $stream = fopen('php://memory', 'w+') ?: throw new LogicException('There is no memory for the output.');
        $exitCode = $this->app->console(array_map(strval(...), str_getcsv($line, ' ', escape: '')), new Output($stream));
        rewind($stream);

        return new CommandResult($exitCode, (string) stream_get_contents($stream));
    }

    /**
     * Check that the database has a row with these values, written as the
     * properties of the model.
     *
     * @param class-string<Model> $model
     */
    protected function assertStored(string $model, mixed ...$values): void
    {
        self::assertTrue(self::search($model, $values)->exists(), "There is no {$model} with these values.");
    }

    /** @param class-string<Model> $model */
    protected function assertNotStored(string $model, mixed ...$values): void
    {
        self::assertFalse(self::search($model, $values)->exists(), "There is a {$model} with these values.");
    }

    /** @return list<Message> what was sent until now, with MAIL_DRIVER=memory */
    protected function sentMails(): array
    {
        $transport = $this->app->container->make(MailTransport::class);

        return $transport instanceof MemoryTransport ? $transport->sent : throw new LogicException('To look at the mails, set MAIL_DRIVER=memory in phpunit.xml.');
    }

    protected function assertMailSent(string $to, ?string $subject = null): Message
    {
        $message = array_find($this->sentMails(), static fn (Message $message): bool => array_any($message->to, static fn ($address): bool => $address->email === $to)
            && ($subject === null || $message->subject === $subject));
        self::assertNotNull($message, "No mail was sent to {$to}".($subject === null ? '.' : " with the subject [{$subject}]."));

        return $message;
    }

    /**
     * @template T of Job
     *
     * @param class-string<T> $job
     *
     * @return T the first one in the queue, with QUEUE_DRIVER=memory
     */
    protected function assertQueued(string $job): Job
    {
        $store = $this->app->container->make(QueueStore::class);
        $jobs = $store instanceof MemoryStore ? $store->jobs() : throw new LogicException('To look at the queue, set QUEUE_DRIVER=memory in phpunit.xml.');
        $found = array_find($jobs, static fn (Job $queued): bool => $queued instanceof $job);
        self::assertInstanceOf($job, $found, "There is no {$job} in the queue.");

        return $found;
    }

    /**
     * Answer the HTTP client without touching the network. Addresses can contain *.
     *
     * @param array<string, IncomingResponse|HttpClientException|array<array-key, mixed>|(Closure(OutgoingRequest): IncomingResponse)> $answers
     */
    protected function fakeHttp(array $answers): FakeTransport
    {
        $transport = new FakeTransport($answers);
        $this->app->container->instance(Transport::class, $transport);

        return $transport;
    }

    /** Replace a disk with an empty folder, deleted at the end of the test. */
    protected function fakeDisk(string $name = 'private'): LocalDisk
    {
        $this->folders[] = $folder = sys_get_temp_dir().'/disk-'.bin2hex(random_bytes(8));
        mkdir($folder, 0700);
        $disk = new LocalDisk($folder, "https://{$name}.example.test", static fn (string $path, int $seconds): string => "https://{$name}.example.test/{$path}?seconds={$seconds}");
        $this->app->container->make(Files::class)->use($name, $disk);

        return $disk;
    }

    /**
     * @param class-string<Model> $model
     * @param array<array-key, mixed> $values
     *
     * @return ModelQuery<Model>
     */
    private static function search(string $model, array $values): ModelQuery
    {
        $query = $model::query();

        foreach ($values as $property => $value) {
            $field = $model::mapper()->fieldOf((string) $property) ?? throw new LogicException("The model [{$model}] has no property [{$property}].");
            $value = $field->toDatabase($value);
            $value === null ? $query->whereNull($field->column) : $query->where($field->column, $value);
        }

        return $query;
    }

    private static function deleteFolder(string $folder): void
    {
        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            $file->isDir() && ! $file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($folder);
    }
}
