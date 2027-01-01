<?php

declare(strict_types=1);

namespace Ardesia\Tests\Feature\Files;

use Ardesia\Config\Env;
use Ardesia\Console\Output;
use Ardesia\Files\Disk;
use Ardesia\Files\FileNotFound;
use Ardesia\Files\Files;
use Ardesia\Files\LocalDisk;
use Ardesia\Foundation\Application;
use Ardesia\Http\UploadedFile;
use Ardesia\Log\LogConfig;
use Ardesia\Support\Clock;
use Ardesia\Testing\Client;
use Ardesia\Tests\Support\TemporaryFolder;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FilesTest extends TestCase
{
    private TemporaryFolder $folder;

    private Application $app;

    #[Before]
    protected function start(): void
    {
        $this->folder = new TemporaryFolder();
        $this->app = Application::configure($this->folder->path)
            ->env(new Env(['APP_URL' => 'https://shop.test', 'APP_KEY' => 'base64:'.base64_encode(str_repeat('k', 32))]))
            ->config(new LogConfig('php://memory'))
            ->create();
    }

    #[After]
    protected function stop(): void
    {
        Clock::unfreeze();
        $this->folder->delete();
    }

    private function files(): Files
    {
        return $this->app->container->make(Files::class);
    }

    #[Test]
    public function files_are_written_read_copied_and_listed(): void
    {
        $disk = new LocalDisk($this->folder->path);
        $disk->write('a/uno.txt', 'uno');
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        fwrite($stream, 'due');
        rewind($stream);
        $disk->write('a/b/due.txt', $stream);
        $disk->copy('a/uno.txt', 'c/copia.txt');
        $disk->move('a/b/due.txt', './c//mosso.txt');

        self::assertSame(['a/uno.txt', 'c/copia.txt', 'c/mosso.txt'], $disk->list(deep: true));
        self::assertSame([], $disk->list());
        self::assertSame(['c/copia.txt', 'c/mosso.txt'], $disk->list('c'));
        self::assertSame(['uno', 'due', 3], [$disk->read('c/copia.txt'), stream_get_contents($disk->stream('c/mosso.txt')), $disk->size('a/uno.txt')]);

        $disk->delete('a/uno.txt');
        $disk->delete('never there');
        self::assertFalse($disk->exists('a/uno.txt'));
        $this->expectException(FileNotFound::class);
        $disk->read('a/uno.txt');
    }

    #[Test]
    #[TestWith(['../secret'])]
    #[TestWith(['a/../../secret'])]
    #[TestWith(['a\\..\\..\\secret'])]
    #[TestWith(["a\0.txt"])]
    public function a_path_never_leaves_the_disk(string $path): void
    {
        $this->expectException(InvalidArgumentException::class);
        new LocalDisk($this->folder->path)->write($path, 'x');
    }

    #[Test]
    public function an_upload_gets_a_new_name_and_the_extension_of_its_content(): void
    {
        $file = $this->folder->write('upload', "\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\0\1\0\0\0\1\x08\6\0\0\0");
        $path = $this->files()->store(new UploadedFile($file, '../../evil.php', 33), 'avatars');

        self::assertMatchesRegularExpression('#^avatars/[0-9a-f-]{36}\.png$#', $path);
        self::assertTrue($this->app->container->make(Disk::class)->exists($path));
        self::assertFileExists("{$this->folder->path}/storage/files/private/{$path}");
    }

    #[Test]
    public function public_files_have_an_address_and_private_ones_do_not(): void
    {
        self::assertSame('https://shop.test/files/a/citt%C3%A0%201.png', $this->files()->disk('public')->url('a/città 1.png'));

        $this->expectException(LogicException::class);
        $this->files()->disk('private')->url('a.png');
    }

    #[Test]
    public function a_private_file_can_be_shared_for_a_while(): void
    {
        Clock::freeze('2027-01-01 10:00:00');
        $disk = $this->files()->disk();
        $disk->write('ordini/città 1.txt', 'ciao');
        $url = $disk->temporaryUrl('ordini/città 1.txt', 60);
        self::assertStringStartsWith('https://shop.test/temporary-files/private/ordini/citt%C3%A0%201.txt?expires=', $url);
        $client = new Client($this->app, 'https://shop.test');

        $client->get($url)->assertOk()->assertSee('ciao')
            ->assertHeader('Content-Type', 'text/plain')
            ->assertHeader('Content-Length', '4')
            ->assertHeader('Content-Disposition', "inline; filename*=UTF-8''citt%C3%A0%201.txt");
        $client->get(str_replace('1.txt', '2.txt', $url))->assertForbidden();
        $client->get(str_replace('private', 'public', $url))->assertForbidden();

        $disk->delete('ordini/città 1.txt');
        $client->get($url)->assertNotFound();
        Clock::travel('+1 minute');
        $client->get($url)->assertForbidden();
    }

    #[Test]
    public function a_page_sent_by_somebody_is_downloaded_not_opened(): void
    {
        $disk = $this->files()->disk();
        $disk->write('note.html', '<html><script>alert(1)</script></html>');

        new Client($this->app, 'https://shop.test')->get($disk->temporaryUrl('note.html', 60))
            ->assertHeader('Content-Disposition', "attachment; filename*=UTF-8''note.html")
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    #[Test]
    public function the_public_disk_is_linked_once(): void
    {
        $this->folder->write('public/index.php', '');
        $quiet = static fn (): Output => new Output(fopen('php://memory', 'w+') ?: STDOUT);

        self::assertSame(0, $this->app->console(['files:link'], $quiet()));
        self::assertSame(0, $this->app->console(['files:link'], $quiet()));
        $this->files()->disk('public')->write('a.txt', 'ciao');
        self::assertSame('ciao', $this->folder->read('public/files/a.txt'));

        unlink("{$this->folder->path}/public/files");
        $this->folder->write('public/files/mine.txt', '');
        self::assertSame(1, $this->app->console(['files:link'], $quiet()));
    }
}
