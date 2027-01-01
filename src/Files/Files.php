<?php

declare(strict_types=1);

namespace Ardesia\Files;

use Ardesia\Foundation\AppConfig;
use Ardesia\Foundation\Paths;
use Ardesia\Http\UploadedFile;
use Ardesia\HttpClient\HttpClient;
use Ardesia\Routing\SignedUrls;
use Ardesia\Support\Uuid;
use InvalidArgumentException;

/** The disks of the application, by name. */
final class Files
{
    /** The route that serves the temporary addresses of local disks. */
    public const string ROUTE = 'ardesia.files';

    /** @var array<string, Disk> */
    private array $disks = [];

    public function __construct(
        private readonly FilesConfig $config,
        private readonly Paths $paths,
        private readonly AppConfig $app,
        private readonly SignedUrls $urls,
        private readonly HttpClient $http,
    ) {
    }

    public function disk(?string $name = null): Disk
    {
        $name ??= $this->config->default;

        return $this->disks[$name] ??= $this->open($name);
    }

    /** Use this disk from now on, as tests do. */
    public function use(string $name, Disk $disk): void
    {
        $this->disks[$name] = $disk;
    }

    /**
     * Store a file sent by a client, under a name that nobody can guess.
     *
     * @return string its path on the disk
     */
    public function store(UploadedFile $file, string $directory = '', ?string $disk = null): string
    {
        $extension = self::extension($file->mimeType());
        $path = ltrim(Path::clean($directory).'/'.Uuid::v7().($extension === null ? '' : ".{$extension}"), '/');
        $content = fopen($file->path, 'r') ?: throw new FileNotFound($file->clientName);

        try {
            $this->disk($disk)->write($path, $content);
        } finally {
            fclose($content);
        }

        return $path;
    }

    private function open(string $name): Disk
    {
        $config = $this->config->disks[$name] ?? match ($name) {
            'private' => new LocalConfig($this->paths->storage('files/private')),
            'public' => new LocalConfig($this->paths->storage('files/public'), $this->app->url.'/files'),
            default => throw new InvalidArgumentException("There is no disk called [{$name}]."),
        };

        return $config instanceof S3Config
            ? new S3Disk($config, $this->http)
            : new LocalDisk($config->directory, $config->url, fn (string $path, int $seconds): string => $this->urls->route(self::ROUTE, ['disk' => $name, 'path' => $path], $seconds));
    }

    /** From the content of the file, never from the name that the client chose. */
    private static function extension(string $type): ?string
    {
        return match ($type) {
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp', 'image/avif' => 'avif', 'image/heic' => 'heic',
            'application/pdf' => 'pdf', 'application/zip' => 'zip', 'text/plain' => 'txt', 'text/csv' => 'csv', 'application/json' => 'json',
            'video/mp4' => 'mp4', 'video/quicktime' => 'mov', 'video/webm' => 'webm', 'audio/mpeg' => 'mp3', 'audio/ogg' => 'ogg', 'audio/x-wav' => 'wav',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            default => null,
        };
    }
}
