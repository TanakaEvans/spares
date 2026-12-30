<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Part;
use App\Support\LicenceDisc;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

/**
 * The shared list-query "trait": one call applies the toolbar's contract —
 * `search` across a whitelist of columns (or `relation.column`), `sort`+`dir`
 * across a whitelist of sort keys, and `date_from`/`date_to` on one column.
 * Everything is opt-in per screen so no column is ever searched/sorted on
 * unless the page advertises it.
 */
trait ListQuery
{
    /**
     * @param  array{
     *     searchable?: array<int,string>,
     *     plates?: array<int,string>,  number plates and the like: "DKR 551 L" is found by "dkr551l"
     *     sortable?: array<string,string>,
     *     defaultSort?: array<string,string>,
     *     dateColumn?: string,
     *     oneOrder?: bool,  true: the sort alone already gives every row its own place
     * }  $config
     */
    protected function listApply(Builder $query, Request $request, array $config): Builder
    {
        $search = trim((string) $request->query('search', ''));

        if ($search !== '' && ! empty($config['searchable'])) {
            $query->where(function ($q) use ($search, $config) {
                foreach ($config['searchable'] as $col) {
                    if (str_contains($col, '.')) {
                        $this->orFoundIn($q, $col, $search);
                    } else {
                        $q->orWhere($col, 'like', "%{$search}%");
                    }
                }
                $plain = LicenceDisc::plain($search);
                foreach ($plain === '' ? [] : $config['plates'] ?? [] as $col) {
                    $q->orWhereRaw("REPLACE(REPLACE(UPPER({$col}), ' ', ''), '-', '') LIKE ?", ["%{$plain}%"]);
                }
            });
        }

        if (! empty($config['dateColumn'])) {
            if ($from = $request->query('date_from')) {
                $query->fromDay($config['dateColumn'], $from);
            }
            if ($to = $request->query('date_to')) {
                $query->untilDay($config['dateColumn'], $to);
            }
        }

        $sortKey = (string) $request->query('sort', '');
        $dir = strtolower((string) $request->query('dir')) === 'asc' ? 'asc' : 'desc';
        $sorts = $sortKey !== '' && isset($config['sortable'][$sortKey]) ? [$config['sortable'][$sortKey] => $dir] : ($config['defaultSort'] ?? ['id' => 'desc']);
        foreach ($sorts as $column => $way) {
            $query->orderBy($column, $way);
        }
        // Rows that are equal keep one order, so that no page and no file has one twice or leaves one out.
        // A number is never given twice, and one more column to sort on costs the database its index.
        $own = $query->getModel()->getTable();
        $unique = '/^('.$own.'\.)?(part|document|customer|supplier|journal|receipt|payment|expense|po|grn|job)_number$/';
        if (! ($config['oneOrder'] ?? false) && ! array_intersect(['id', $id = $query->getModel()->getQualifiedKeyName()], array_keys($sorts)) && ! preg_grep($unique, array_keys($sorts))) {
            $query->orderBy($id, end($sorts));
        }

        return $query;
    }

    /**
     * "customer.name": first the few customers, then their documents. Asked the other way round the
     * database looks up the customer of every document there is.
     */
    private function orFoundIn(Builder $q, string $column, string $search): void
    {
        [$name, $column] = explode('.', $column, 2);
        $relation = $q->getModel()->{$name}();
        $like = fn (Builder $r) => $relation->getRelated() instanceof Part ? $r->search($search) : $r->where($column, 'like', "%{$search}%");
        if (! $relation instanceof BelongsTo) {
            $q->orWhereHas($name, $like);

            return;
        }
        $most = 1000;
        $ids = $like($relation->getRelated()->newQuery())->limit($most + 1)->pluck($relation->getOwnerKeyName());
        match (true) {
            $ids->isEmpty() => $q->orWhereRaw('0 = 1'),
            $ids->count() > $most => $q->orWhereHas($name, $like),
            default => $q->orWhereIn($relation->getQualifiedForeignKeyName(), $ids),
        };
    }

    /**
     * The toolbar's filter state to echo back to the page — merge the keys the
     * screen itself owns (status pills, type, on_hold…) on top.
     */
    protected function listFilters(Request $request, array $screenKeys = []): array
    {
        return $request->only(array_merge(
            ['search', 'sort', 'dir', 'date_from', 'date_to'],
            $screenKeys
        ));
    }
}
