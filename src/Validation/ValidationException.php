<?php

declare(strict_types=1);

namespace Ardesia\Validation;

use Ardesia\Http\HttpException;
use Ardesia\Http\Request;
use Ardesia\Http\Responsable;
use Ardesia\Http\Response;
use Ardesia\Session\Session;

/**
 * The input is not valid. An API gets a 422 with the errors of each field;
 * a form goes back to its page, which finds them in the session.
 */
final class ValidationException extends HttpException implements Responsable
{
    /** @param non-empty-array<string, non-empty-list<string>> $errors by field, with dots for nested ones */
    public function __construct(public readonly array $errors)
    {
        $count = array_sum(array_map(count(...), $errors)) - 1;
        $first = array_first($errors)[0];

        parent::__construct(422, $count === 0 ? $first : "{$first} (and {$count} more)");
    }

    /** For a check that only the code can make, such as a wrong password. */
    public static function field(string $field, string $message): self
    {
        return new self([$field => [$message]]);
    }

    public function toResponse(Request $request): Response
    {
        $session = $request->attribute(Session::class);

        if (! $session instanceof Session || $request->wantsJson() || $request->isJson()) {
            return Response::json(['message' => $this->getMessage(), 'errors' => $this->errors], $this->status);
        }

        $session->flashForm($this->errors, $request->input->all());
        $page = $request->headers->get('Referer') ?? '';

        // Only back to one of our own pages.
        return Response::redirect(str_starts_with($page, $request->origin().'/') ? $page : '/', 303);
    }
}
