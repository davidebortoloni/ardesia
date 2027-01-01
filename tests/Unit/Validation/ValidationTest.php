<?php

declare(strict_types=1);

namespace Ardesia\Tests\Unit\Validation;

use Ardesia\Container\Container;
use Ardesia\Http\UploadedFile;
use Ardesia\Support\Translator;
use Ardesia\Tests\Support\TemporaryFolder;
use Ardesia\Validation\After;
use Ardesia\Validation\Count;
use Ardesia\Validation\Data;
use Ardesia\Validation\Email;
use Ardesia\Validation\File;
use Ardesia\Validation\Length;
use Ardesia\Validation\ListOf;
use Ardesia\Validation\Messages;
use Ardesia\Validation\Password;
use Ardesia\Validation\Range;
use Ardesia\Validation\Same;
use Ardesia\Validation\ValidationException;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

enum Size: string
{
    case Small = 's';
    case Large = 'l';
}

final readonly class Line extends Data
{
    public function __construct(
        #[Range(min: 1)]
        public int $quantity,
        public Size $size = Size::Small,
    ) {
    }
}

final readonly class Order extends Data
{
    public function __construct(
        #[Length(min: 2, max: 10)]
        public string $customerName,
        #[Email]
        public string $email,
        /** @var list<Line> */
        #[ListOf(Line::class), Count(min: 1)]
        public array $lines,
        #[After('2027-01-01')]
        public ?DateTimeImmutable $deliverOn = null,
        public bool $gift = false,
        public float $discount = 0.5,
        /** @var list<int> */
        #[ListOf('int')]
        public array $tags = [],
    ) {
    }
}

final readonly class Registration extends Data
{
    public function __construct(
        #[Password, Same('password_again')]
        public string $password,
    ) {
    }
}

final readonly class Avatar extends Data
{
    public function __construct(
        #[File(maxKilobytes: 1, types: ['image/*'])]
        public UploadedFile $photo,
    ) {
    }
}

final class ValidationTest extends TestCase
{
    private const array VALID = ['customer_name' => ' Anna ', 'email' => 'anna@example.test', 'lines' => [['quantity' => '2', 'size' => 'l']]];

    /**
     * @param class-string<Data> $class
     * @param array<string, mixed> $input
     *
     * @return array<string, list<string>>
     */
    private function errors(string $class, array $input, Container $container = new Container()): array
    {
        try {
            $class::from($input, $container);
        } catch (ValidationException $exception) {
            return $exception->errors;
        }

        return [];
    }

    #[Test]
    public function input_becomes_typed_values(): void
    {
        $order = Order::from([...self::VALID, 'deliver_on' => '2027-02-03', 'gift' => 'on', 'tags' => ['1', 2]], new Container());

        self::assertSame('Anna', $order->customerName);
        self::assertEquals([new Line(2, Size::Large)], $order->lines);
        self::assertSame('2027-02-03', $order->deliverOn?->format('Y-m-d'));
        self::assertTrue($order->gift);
        self::assertSame(0.5, $order->discount);
        self::assertSame([1, 2], $order->tags);
    }

    #[Test]
    public function every_problem_is_listed_with_its_place(): void
    {
        $errors = $this->errors(Order::class, [
            'customer_name' => 'A',
            'email' => 'nope',
            'lines' => [['quantity' => 0], ['size' => 'xl', 'quantity' => 'two']],
            'tags' => [1, 'x'],
        ]);

        self::assertSame([
            'customer_name' => ['The customer name must have at least 2 characters.'],
            'email' => ['The email must be an email address.'],
            'lines.0.quantity' => ['The quantity must be at least 1.'],
            'lines.1.quantity' => ['The quantity must be a whole number.'],
            'lines.1.size' => ['The size must be one of: s, l.'],
            'tags.1' => ['The 1 must be a whole number.'],
        ], $errors);
    }

    #[Test]
    public function missing_empty_and_null_are_told_apart(): void
    {
        self::assertSame(['The email is required.'], $this->errors(Order::class, [...self::VALID, 'email' => '  '])['email']);
        self::assertNull(Order::from([...self::VALID, 'deliver_on' => ''], new Container())->deliverOn);
        self::assertSame(['The lines must have at least 1 items.'], $this->errors(Order::class, [...self::VALID, 'lines' => []])['lines']);
    }

    #[Test]
    #[TestWith(['tomorrow'])]
    #[TestWith(['2027-02-31'])]
    #[TestWith(['2026-12-31'])]
    #[TestWith([['2027-03-01']])]
    public function wrong_dates_are_refused(mixed $date): void
    {
        self::assertArrayHasKey('deliver_on', $this->errors(Order::class, [...self::VALID, 'deliver_on' => $date]));
    }

    #[Test]
    #[TestWith([['a' => 1]])]
    #[TestWith([true])]
    public function text_cannot_be_another_type(mixed $value): void
    {
        self::assertSame(['The customer name must be text.'], $this->errors(Order::class, [...self::VALID, 'customer_name' => $value])['customer_name']);
    }

    #[Test]
    public function passwords_must_be_long_varied_and_repeated(): void
    {
        $check = fn (string $password, string $again): array => $this->errors(Registration::class, ['password' => $password, 'password_again' => $again])['password'] ?? [];

        self::assertSame([], $check('slate roof at dawn', 'slate roof at dawn'));
        self::assertCount(1, $check('slate roof at dawn', 'different'));
        self::assertCount(1, $check('password12', 'password12'));
        self::assertCount(1, $check('aaaaaaaaaaaa', 'aaaaaaaaaaaa'));
        self::assertCount(1, $check('short', 'short'));
    }

    #[Test]
    public function files_are_judged_by_their_content(): void
    {
        $folder = new TemporaryFolder();

        try {
            $gif = $folder->write('a.txt', base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'));
            $script = $folder->write('b.gif', '<?php echo 1;');

            self::assertSame([], $this->errors(Avatar::class, ['photo' => new UploadedFile($gif, 'a.gif', 42)]));
            self::assertSame(['The photo must be a file of type: image/*.'], $this->errors(Avatar::class, ['photo' => new UploadedFile($script, 'b.gif', 13)])['photo']);
            self::assertSame(['The photo must not be larger than 1 KB.'], $this->errors(Avatar::class, ['photo' => new UploadedFile($gif, 'a.gif', 5000)])['photo']);
            self::assertSame(['The photo must be a file.'], $this->errors(Avatar::class, ['photo' => $gif])['photo']);
        } finally {
            $folder->delete();
        }
    }

    #[Test]
    public function messages_can_be_translated(): void
    {
        $folder = new TemporaryFolder();
        $folder->write('it.php', "<?php return ['validation' => ['required' => 'Il campo :field è obbligatorio.'], 'fields' => ['email' => 'posta'], 'mele' => 'nessuna mela|una mela|:count mele'];");

        try {
            $container = new Container();
            $translator = new Translator($folder->path, 'it');
            $container->instance(Messages::class, new Messages($translator));

            self::assertSame(['Il campo posta è obbligatorio.'], $this->errors(Order::class, [...self::VALID, 'email' => null], $container)['email']);
            self::assertSame('3 mele', $translator->choose('mele', 3));
            self::assertSame('una mela', $translator->choose('mele', 1));
            self::assertSame('missing.key', $translator->in('../../etc')->get('missing.key'));
        } finally {
            $folder->delete();
        }
    }
}
