<?php

declare(strict_types=1);

namespace Ardesia\Validation;

use Ardesia\Support\Str;
use Ardesia\Support\Translator;

/** Writes the text of a failure in the language of the application. */
final readonly class Messages
{
    private const array ENGLISH = [
        'required' => 'The :field is required.',
        'string' => 'The :field must be text.',
        'int' => 'The :field must be a whole number.',
        'float' => 'The :field must be a number.',
        'bool' => 'The :field must be true or false.',
        'array' => 'The :field must be a list.',
        'date' => 'The :field must be a date.',
        'file' => 'The :field must be a file.',
        'upload' => 'The :field could not be uploaded.',
        'enum' => 'The :field must be one of: :allowed.',
        'length.min' => 'The :field must have at least :min characters.',
        'length.max' => 'The :field must have at most :max characters.',
        'range.min' => 'The :field must be at least :min.',
        'range.max' => 'The :field must be at most :max.',
        'count.min' => 'The :field must have at least :min items.',
        'count.max' => 'The :field must have at most :max items.',
        'email' => 'The :field must be an email address.',
        'url' => 'The :field must be a web address.',
        'pattern' => 'The :field has the wrong format.',
        'one_of' => 'The :field must be one of: :allowed.',
        'same' => 'The :field must match :other.',
        'unique' => 'The :field has already been taken.',
        'exists' => 'The :field does not exist.',
        'after' => 'The :field must be after :date.',
        'before' => 'The :field must be before :date.',
        'distinct' => 'The :field has repeated items.',
        'file.size' => 'The :field must not be larger than :max KB.',
        'file.type' => 'The :field must be a file of type: :allowed.',
        'uuid' => 'The :field must be a UUID.',
        'password' => 'The :field must have at least :min characters, and must not be a common password.',
    ];

    public function __construct(private ?Translator $translator = null)
    {
    }

    public function text(string $field, Failure $failure): string
    {
        $name = str_replace('_', ' ', Str::snake(substr((string) strrchr('.'.$field, '.'), 1)));
        $values = ['field' => $this->translator?->find("fields.{$field}") ?? $name, ...$failure->values];
        $text = $this->translator?->find("validation.{$failure->message}") ?? self::ENGLISH[$failure->message] ?? $failure->message;

        return Translator::fill($text, $values);
    }
}
