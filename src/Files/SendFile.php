<?php

declare(strict_types=1);

namespace Ardesia\Files;

use Ardesia\Http\HttpException;
use Ardesia\Http\Response;
use finfo;
use InvalidArgumentException;

/** Answers the temporary addresses of local disks. */
final readonly class SendFile
{
    /** What a browser may open in place: nothing that can run a script on this site. */
    private const array SHOWN = [
        'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif', 'application/pdf', 'text/plain',
        'audio/mpeg', 'audio/ogg', 'video/mp4', 'video/webm',
    ];

    public function __construct(private Files $files)
    {
    }

    public function __invoke(string $disk, string $path): Response
    {
        try {
            $files = $this->files->disk($disk);
            $content = $files->stream($path);
        } catch (FileNotFound|InvalidArgumentException) {
            throw HttpException::notFound();
        }

        $type = new finfo(FILEINFO_MIME_TYPE)->buffer((string) fread($content, 4096)) ?: 'application/octet-stream';
        rewind($content);

        return Response::stream(static function () use ($content): void {
            fpassthru($content);
            fclose($content);
        }, $type)
            ->withHeader('Content-Length', (string) $files->size($path))
            ->withHeader('Content-Disposition', (in_array($type, self::SHOWN, true) ? 'inline' : 'attachment')."; filename*=UTF-8''".rawurlencode(basename($path)))
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Cache-Control', 'private, no-store');
    }
}
