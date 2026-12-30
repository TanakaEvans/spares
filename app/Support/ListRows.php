<?php

namespace App\Support;

use App\Services\Background;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use IteratorAggregate;
use Traversable;

/** The rows of a list for a file, read a thousand at a time. */
class ListRows implements IteratorAggregate
{
    /** More than this is made behind the screen. */
    public const AT_ONCE = 5_000;

    /** No file has more. A spreadsheet of this size opens slowly already. */
    public const MOST = 100_000;

    private ?int $count = null;

    /** @param  Closure(mixed): array<int, mixed>  $row */
    public function __construct(private readonly Builder $query, private readonly Closure $row, private int $most = self::MOST) {}

    public function count(): int
    {
        return $this->count ??= LongList::countUpTo($this->query, $this->most);
    }

    public function atMost(int $rows): static
    {
        $this->most = $rows;
        $this->count = null;

        return $this;
    }

    public function getIterator(): Traversable
    {
        $of = $this->count();
        for ($at = 0; $at < $of; $at += 1000) {
            foreach ((clone $this->query)->offset($at)->limit(min(1000, $of - $at))->get() as $model) {
                yield ($this->row)($model);
            }
            Background::step(min($of, $at + 1000), $of);
        }
    }
}
