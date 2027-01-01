<?php

declare(strict_types=1);

namespace Ardesia\Tests\Feature\Database;

use Ardesia\Database\Query\Builder;
use Ardesia\Database\Query\Conditions;
use Ardesia\Database\Query\Raw;
use Ardesia\Database\QueryException;
use Ardesia\Pagination\CursorRequest;
use Ardesia\Pagination\PageRequest;
use Ardesia\Support\Collection;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

final class QueryTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function people(): Builder
    {
        return $this->database->table('people');
    }

    private function names(Builder $query): array
    {
        return $query->orderBy('people.id')->pluck('people.name')->all();
    }

    #[Test]
    public function conditions_combine_as_written(): void
    {
        self::assertSame(['Anna', 'Carla'], $this->names($this->people()->where('age', '>', 30)));
        self::assertSame(['Anna', 'Bruno'], $this->names($this->people()->where('name', 'Anna')->orWhere('age', '<', 25)));
        self::assertSame(['Bruno'], $this->names($this->people()->where('age', '<', 40)->where(fn (Conditions $any) => $any->where('name', 'Bruno')->orWhere('name', 'Carla'))));
        self::assertSame(['Carla'], $this->names($this->people()->whereNot(fn (Conditions $group) => $group->where('name', 'Anna')->orWhere('name', 'Bruno'))));
        self::assertSame(['Anna', 'Bruno'], $this->names($this->people()->whereBetween('age', 20, 31)));
    }

    #[Test]
    public function null_is_compared_the_sql_way(): void
    {
        self::assertSame(['Carla'], $this->names($this->people()->where('email', null)));
        self::assertSame(['Anna', 'Bruno'], $this->names($this->people()->where('email', '!=', null)));
    }

    #[Test]
    public function lists_can_be_empty(): void
    {
        self::assertSame([], $this->names($this->people()->whereIn('id', [])));
        self::assertCount(3, $this->names($this->people()->whereNotIn('id', [])));
        self::assertSame(['Anna', 'Carla'], $this->names($this->people()->whereIn('id', new Collection([1, 3]))));
    }

    #[Test]
    public function searched_text_has_no_wildcards(): void
    {
        $posts = $this->database->table('posts');

        self::assertSame(['100% slate'], (clone $posts)->whereContains('title', '100%')->pluck('title')->all());
        self::assertSame(['Chalk'], (clone $posts)->whereContains('title', 'hal')->pluck('title')->all());
    }

    #[Test]
    public function values_never_become_sql(): void
    {
        $attack = "x' or '1'='1";

        self::assertSame([], $this->names($this->people()->where('name', $attack)));
        self::assertStringNotContainsString('or', $this->people()->where('name', $attack)->compile()[0]);
    }

    #[Test]
    public function an_array_from_a_request_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->people()->where('name', ['$ne' => '']);
    }

    #[Test]
    public function an_operator_cannot_carry_sql(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->people()->where('age', '> 0 or 1 =', 1);
    }

    #[Test]
    public function json_values_are_reached_with_arrows(): void
    {
        self::assertSame(['Anna'], $this->names($this->people()->where('settings->theme->color', 'red')));
    }

    #[Test]
    public function joins_groups_and_having(): void
    {
        $rows = $this->people()
            ->leftJoin('posts', 'posts.person_id', '=', 'people.id')
            ->select('people.name')->selectRaw('coalesce(sum(votes), 0) as total')
            ->groupBy('people.id', 'people.name')
            ->having(fn (Conditions $having) => $having->where(new Raw('count(posts.id)'), '>=', 1))
            ->orderBy('people.id')->rows();

        self::assertSame(['Anna', 'Bruno'], array_column($rows, 'name'));
        self::assertEquals([8, 8], array_column($rows, 'total'));
    }

    #[Test]
    public function subqueries_keep_their_values_in_order(): void
    {
        $best = $this->database->table('posts')->whereColumn('posts.person_id', '=', 'people.id')->where('votes', '>', 4)->selectRaw('max(votes)');
        $rows = $this->people()->select('name')->selectSub($best, 'best')->where('age', '<', 40)->orderBy('id')->rows();

        self::assertEquals([5, 8], array_column($rows, 'best'));
        self::assertSame(['Carla'], $this->names($this->people()->whereNotExists($this->database->table('posts')->whereColumn('posts.person_id', '=', 'people.id'))));
    }

    #[Test]
    public function aggregates_look_at_the_result_when_it_is_limited(): void
    {
        self::assertSame(3, $this->people()->count());
        self::assertSame(2, $this->people()->limit(2)->count());
        self::assertSame(2, $this->database->table('posts')->select('person_id')->distinct()->count());
        self::assertSame(100, $this->people()->sum('age'));
        self::assertEqualsWithDelta(33.33, $this->people()->avg('age'), 0.01);
        self::assertNull($this->people()->where('id', 99)->avg('age'));
        self::assertTrue($this->people()->where('name', 'Anna')->exists());
    }

    #[Test]
    public function writes_report_what_they_changed(): void
    {
        self::assertSame(4, $this->people()->insertGetId(['name' => 'Dario', 'age' => 50]));
        self::assertSame(1, $this->people()->where('name', 'Dario')->update(['age' => 51]));
        self::assertSame(1, $this->database->table('posts')->where('id', 1)->increment('votes', 2, ['title' => 'Slate']));
        self::assertEquals(['id' => 1, 'person_id' => 1, 'title' => 'Slate', 'votes' => 7], $this->database->table('posts')->find(1));
        self::assertSame(1, $this->people()->where('name', 'Dario')->delete());
    }

    #[Test]
    public function upsert_inserts_or_updates(): void
    {
        $this->people()->upsert([
            ['email' => 'anna@example.test', 'name' => 'Anna Maria', 'age' => 99],
            ['email' => 'eva@example.test', 'name' => 'Eva', 'age' => 20],
        ], ['email'], ['name']);

        self::assertSame(['Anna Maria', 'Bruno', 'Carla', 'Eva'], $this->names($this->people()));
        self::assertSame(31, $this->people()->where('email', 'anna@example.test')->value('age'));

        $this->people()->insertOrIgnore(['email' => 'anna@example.test', 'name' => 'Other', 'age' => 1]);
        self::assertSame('Anna Maria', $this->people()->where('email', 'anna@example.test')->value('name'));
    }

    #[Test]
    public function an_update_never_ignores_a_limit(): void
    {
        $this->expectException(LogicException::class);

        $this->people()->limit(1)->update(['age' => 0]);
    }

    #[Test]
    public function unique_violations_are_recognised_and_hide_the_values(): void
    {
        try {
            $this->people()->insert(['name' => 'Copy', 'email' => 'anna@example.test']);
            self::fail('The insert should have failed.');
        } catch (QueryException $exception) {
            self::assertTrue($exception->isUniqueViolation());
            self::assertStringContainsString('insert into', $exception->sql);
            self::assertStringNotContainsString('Copy', $exception->sql);
        }
    }

    #[Test]
    public function transactions_nest_and_roll_back_only_what_failed(): void
    {
        $committed = [];

        $this->database->transaction(function () use (&$committed): void {
            $this->people()->insert(['name' => 'Outer']);
            $this->connection()->afterCommit(function () use (&$committed): void {
                $committed[] = 'done';
            });

            try {
                $this->database->transaction(function (): void {
                    $this->people()->insert(['name' => 'Inner']);

                    throw new RuntimeException('stop');
                });
            } catch (RuntimeException) {
            }

            self::assertSame([], $committed);
        });

        self::assertSame(['done'], $committed);
        self::assertSame(['Anna', 'Bruno', 'Carla', 'Outer'], $this->names($this->people()));
    }

    #[Test]
    public function reset_undoes_a_transaction_left_open(): void
    {
        $open = new \ReflectionMethod($this->connection(), 'begin');
        $open->invoke($this->connection());
        $this->people()->delete();

        $this->database->reset();

        self::assertSame(3, $this->people()->count());
    }

    #[Test]
    public function pages_know_their_neighbours(): void
    {
        $page = $this->people()->orderBy('id')->paginate(new PageRequest(2, 2, 'https://a.test/people', ['q' => 'x']));

        self::assertSame(['Carla'], array_column($page->items, 'name'));
        self::assertSame(3, $page->total);
        self::assertSame('https://a.test/people?q=x&page=1', $page->previousUrl());
        self::assertNull($page->nextUrl());
    }

    #[Test]
    public function long_page_lists_are_shortened(): void
    {
        $page = new \Ardesia\Pagination\Page([], 2000, new PageRequest(50, 20));
        $labels = array_column($page->links(), 'label');

        self::assertSame(['&laquo; Previous', '1', '2', '...', '47', '48', '49', '50', '51', '52', '53', '...', '99', '100', 'Next &raquo;'], $labels);
    }

    #[Test]
    public function cursors_walk_the_whole_table_once(): void
    {
        $seen = [];
        $cursor = null;

        do {
            $page = $this->database->table('posts')->orderByDesc('person_id')->orderBy('id')->cursorPaginate(new CursorRequest($cursor, 2));
            $seen = [...$seen, ...array_column($page->items, 'id')];
            parse_str((string) parse_url((string) $page->nextUrl, PHP_URL_QUERY), $query);
            $cursor = $query['cursor'] ?? null;
        } while ($cursor !== null);

        self::assertSame([3, 1, 2], $seen);
    }

    #[Test]
    public function chunks_and_cursors_cover_every_row(): void
    {
        $sizes = [];
        $this->people()->chunkById(2, function (Collection $rows) use (&$sizes): void {
            $sizes[] = $rows->count();
        });

        self::assertSame([2, 1], $sizes);
        self::assertCount(3, iterator_to_array($this->people()->cursor()));
    }
}
