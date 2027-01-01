<?php

declare(strict_types=1);

namespace Ardesia\Tests\Unit\Http;

use Ardesia\Http\Headers;
use Ardesia\Http\HttpException;
use Ardesia\Http\Method;
use Ardesia\Http\Request;
use Ardesia\Http\UploadedFile;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RequestTest extends TestCase
{
    #[Test]
    public function input_reads_json_or_the_form(): void
    {
        $json = new Request(Method::Post, '/', headers: new Headers(['Content-Type' => 'application/json; charset=utf-8']), body: '{"user":{"age":"41"},"ok":true}');
        $form = new Request(Method::Post, '/', form: ['user' => ['age' => '41']]);

        self::assertSame(41, $json->input->int('user.age'));
        self::assertTrue($json->input->bool('ok'));
        self::assertSame(41, $form->input->int('user.age'));
    }

    #[Test]
    public function broken_json_is_a_bad_request(): void
    {
        $this->expectExceptionObject(new HttpException(400, 'The request body is not valid JSON.'));

        new Request(Method::Post, '/', headers: new Headers(['Content-Type' => 'application/json']), body: '{')->input->all();
    }

    #[Test]
    public function typed_input_falls_back_when_the_value_does_not_fit(): void
    {
        $query = new Request(Method::Get, '/', query: ['page' => 'two', 'tags' => ['a'], 'zero' => '0', 'null' => null])->query;

        self::assertSame(1, $query->int('page', 1));
        self::assertNull($query->string('tags'));
        self::assertSame(0, $query->int('zero', 9));
        self::assertFalse($query->bool('zero', true));
        self::assertTrue($query->has('null'));
        self::assertFalse($query->has('missing'));
    }

    #[Test]
    #[TestWith(['application/json', true])]
    #[TestWith(['application/vnd.api+json, text/html', true])]
    #[TestWith(['text/html, application/json', false])]
    #[TestWith(['*/*', false])]
    public function it_knows_when_the_client_prefers_json(string $accept, bool $expected): void
    {
        self::assertSame($expected, new Request(Method::Get, '/', headers: new Headers(['accept' => $accept]))->wantsJson());
    }

    #[Test]
    public function attributes_never_change_the_original_request(): void
    {
        $request = new Request(Method::Get, '/');
        $copy = $request->withAttribute('user', 7);

        self::assertSame(7, $copy->attribute('user'));
        self::assertNull($request->attribute('user'));
    }

    #[Test]
    public function uploaded_files_take_the_shape_of_the_form(): void
    {
        $tree = UploadedFile::tree([
            'avatar' => ['name' => 'me.png', 'type' => 'image/png', 'tmp_name' => '/tmp/a', 'error' => 0, 'size' => 10],
            'empty' => ['name' => '', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0],
            'photos' => ['name' => ['x' => 'x.png'], 'type' => ['x' => ''], 'tmp_name' => ['x' => '/tmp/x'], 'error' => ['x' => 0], 'size' => ['x' => 3]],
        ]);

        $request = new Request(Method::Post, '/', files: $tree);

        self::assertSame('me.png', $request->file('avatar')?->clientName);
        self::assertSame('/tmp/x', $request->file('photos.x')?->path);
        self::assertNull($request->file('empty'));
    }
}
