<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;

/**
 * One page of a list, for every list screen: `$query->pages(25)`. It is what paginate() gives, but it never
 * counts further than MOST rows. To count two million invoices, or to leaf to the last one, the database must
 * walk past all of them; nobody looks for an invoice on page 5 000. Older rows are found with the search, the
 * dates or by turning the order round.
 */
class LongList extends LengthAwarePaginator
{
    public const MOST = 10_000;

    private bool $more = false;

    public static function register(): void
    {
        Builder::macro('pages', fn (int $size) => LongList::of($this, $size));
    }

    public static function of(Builder $query, int $size): self
    {
        $count = self::countUpTo($query, self::MOST + 1);
        $total = min($count, self::MOST);
        $page = min(Paginator::resolveCurrentPage(), max(1, (int) ceil(self::MOST / $size)));

        $list = new self($total ? self::rows($query->forPage($page, $size)) : $query->getModel()->newCollection(), $total, $size, $page, ['path' => Paginator::resolveCurrentPath(), 'pageName' => 'page']);
        $list->more = $count > self::MOST;

        return $list;
    }

    /** First which rows, from an index alone when there is one; then everything of those few. */
    private static function rows(Builder $query): Collection
    {
        $base = $query->getQuery();
        if ($base->columns || $base->joins || $base->groups || $base->unions || $base->havings || $base->distinct) {
            return $query->get(); // the order may lean on what was chosen or joined
        }
        $key = $query->getModel()->getQualifiedKeyName();
        $ids = $query->toBase()->pluck($key)->all();
        $all = $query->getModel()->newCollection();
        if ($ids !== []) {
            $base->offset = $base->limit = null;
            $all = $query->whereIntegerInRaw($key, $ids)->get();
        }

        return $all;
    }

    /** How many rows, but never counts further than this. */
    public static function countUpTo(Builder $query, int $most): int
    {
        $some = $query->toBase()->cloneWithout(['orders', 'columns'])->cloneWithoutBindings(['order', 'select']);

        return DB::connection($query->getModel()->getConnectionName())->query()->fromSub($some->selectRaw('1 as one')->limit($most), 'counted')->count();
    }

    public function toArray(): array
    {
        return parent::toArray() + ['more' => $this->more];
    }
}
