<?php

declare(strict_types=1);

namespace Ardesia\Testing;

use Ardesia\Support\Clock;
use DateTimeImmutable;
use InvalidArgumentException;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;
use UnitEnum;

/**
 * Invented values for tests and for the data to start from. With the same seed
 * they are always the same, so a test that failed once fails again.
 */
final class Fake
{
    private const array FIRST_NAMES = ['Ada', 'Alma', 'Anna', 'Bruno', 'Carlo', 'Chiara', 'Clara', 'Daniel', 'Elena', 'Emma', 'Felix', 'Giulia', 'Grace', 'Hugo', 'Ida', 'Ivo', 'Julia', 'Kai', 'Lara', 'Leo', 'Linus', 'Lucia', 'Marco', 'Maya', 'Milo', 'Nadia', 'Nina', 'Nora', 'Omar', 'Oscar', 'Paolo', 'Petra', 'Rita', 'Samir', 'Sara', 'Sofia', 'Theo', 'Tim', 'Vera', 'Zoe'];

    private const array LAST_NAMES = ['Abbott', 'Alves', 'Bauer', 'Bellini', 'Berg', 'Bianchi', 'Clarke', 'Conti', 'Costa', 'Dubois', 'Ferrari', 'Fischer', 'Fontana', 'Garcia', 'Gray', 'Greco', 'Haas', 'Jensen', 'Keller', 'Khan', 'Kim', 'Larsen', 'Lopez', 'Marino', 'Martin', 'Meyer', 'Moretti', 'Murphy', 'Nowak', 'Okafor', 'Patel', 'Ricci', 'Rossi', 'Russo', 'Sato', 'Silva', 'Smith', 'Varga', 'Weber', 'Young'];

    private const array CITIES = ['Amsterdam', 'Athens', 'Barcelona', 'Berlin', 'Bologna', 'Brno', 'Dublin', 'Genoa', 'Ghent', 'Helsinki', 'Kyoto', 'Lima', 'Lisbon', 'London', 'Lyon', 'Milan', 'Montreal', 'Naples', 'Oslo', 'Porto', 'Prague', 'Quito', 'Riga', 'Rome', 'Seville', 'Tallinn', 'Turin', 'Vienna', 'Warsaw', 'Zagreb'];

    private const array WORDS = ['above', 'again', 'among', 'answer', 'autumn', 'board', 'bread', 'bridge', 'bright', 'carry', 'chalk', 'clean', 'cloud', 'corner', 'early', 'evening', 'every', 'field', 'flour', 'garden', 'gentle', 'harbour', 'hidden', 'island', 'kitchen', 'ladder', 'lantern', 'letter', 'little', 'market', 'matter', 'morning', 'mountain', 'music', 'narrow', 'never', 'number', 'ocean', 'often', 'orange', 'paper', 'pencil', 'people', 'quiet', 'rather', 'river', 'salt', 'school', 'season', 'silver', 'simple', 'slate', 'slow', 'small', 'stone', 'story', 'street', 'summer', 'table', 'train', 'under', 'valley', 'velvet', 'village', 'water', 'window', 'winter', 'wooden', 'write', 'yellow'];

    private static ?Randomizer $random = null;

    /** Start again from a number. Every test does it, with a number made from its name. */
    public static function seed(int $seed): void
    {
        self::$random = new Randomizer(new Xoshiro256StarStar($seed));
    }

    public function firstName(): string
    {
        return $this->oneOf(self::FIRST_NAMES);
    }

    public function lastName(): string
    {
        return $this->oneOf(self::LAST_NAMES);
    }

    public function name(): string
    {
        return "{$this->firstName()} {$this->lastName()}";
    }

    /** On a domain that can never receive mail. Practically never the same twice. */
    public function email(): string
    {
        return strtolower("{$this->firstName()}.{$this->lastName()}.{$this->letters(6)}@example.test");
    }

    public function phone(): string
    {
        return '+1 555 '.$this->digits(3).' '.$this->digits(4);
    }

    public function city(): string
    {
        return $this->oneOf(self::CITIES);
    }

    public function word(): string
    {
        return $this->oneOf(self::WORDS);
    }

    public function words(int $count = 3): string
    {
        return implode(' ', array_map(fn (): string => $this->word(), range(1, max($count, 1))));
    }

    public function sentence(int $words = 8): string
    {
        return ucfirst($this->words($words)).'.';
    }

    public function paragraph(int $sentences = 4): string
    {
        return implode(' ', array_map(fn (): string => $this->sentence($this->number(5, 12)), range(1, max($sentences, 1))));
    }

    public function text(int $paragraphs = 3): string
    {
        return implode("\n\n", array_map(fn (): string => $this->paragraph(), range(1, max($paragraphs, 1))));
    }

    public function slug(int $words = 3): string
    {
        return strtr($this->words($words), ' ', '-').'-'.$this->letters(4);
    }

    public function url(): string
    {
        return "https://{$this->word()}.example.test/{$this->slug()}";
    }

    public function number(int $from = 0, int $to = 1000): int
    {
        return self::random()->getInt($from, $to);
    }

    public function decimal(float $from = 0, float $to = 1000, int $decimals = 2): float
    {
        return round(self::random()->getFloat($from, $to), $decimals);
    }

    /** @param int<0, 100> $chance how many times in a hundred it is true */
    public function boolean(int $chance = 50): bool
    {
        return $this->number(1, 100) <= $chance;
    }

    /** A moment between two others, as in date('-1 year', 'now'). */
    public function date(string $from = '-1 year', string $to = 'now'): DateTimeImmutable
    {
        return new DateTimeImmutable('@'.$this->number(Clock::now()->modify($from)->getTimestamp(), Clock::now()->modify($to)->getTimestamp()));
    }

    /**
     * @template T
     *
     * @param array<array-key, T> $choices
     *
     * @return T
     */
    public function oneOf(array $choices): mixed
    {
        return $choices === [] ? throw new InvalidArgumentException('There is nothing to choose from.') : array_values($choices)[$this->number(0, count($choices) - 1)];
    }

    /**
     * @template T of UnitEnum
     *
     * @param class-string<T> $enum
     *
     * @return T one of its cases
     */
    public function caseOf(string $enum): UnitEnum
    {
        return $this->oneOf($enum::cases());
    }

    public function letters(int $length = 8): string
    {
        return self::random()->getBytesFromString('abcdefghijklmnopqrstuvwxyz', max($length, 1));
    }

    public function digits(int $length = 4): string
    {
        return self::random()->getBytesFromString('0123456789', max($length, 1));
    }

    private static function random(): Randomizer
    {
        return self::$random ??= new Randomizer();
    }
}
