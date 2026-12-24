<?php

namespace App\Services;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Question;
use Illuminate\Support\Facades\DB;

/**
 * The words and numbers by which a part is found, one row for each word of each part
 * (docs/operations/speed-and-size.md). Reading half a million descriptions one by one takes seconds. The word
 * search that the database brings along is quick for one person, but lets the others wait in a queue.
 *
 * Words of the description are kept as they are. Of a number every ending is kept too, so that "5561" finds
 * 03C115561H.
 */
class PartWords
{
    /** An ending of a number that is shorter than this is not kept. */
    private const ENDING = 2;

    private const LONGEST = 40;

    /** Which word is the rarest: count no further than this. */
    private const FEW = 3000;

    private const SOME = 500;

    /** So many parts can still be named one by one. */
    private const MANY = 20_000;

    /** @param  iterable<string|null>  $numbers  @return list<string> */
    public static function of(string $description, iterable $numbers): array
    {
        $words = [];
        foreach (preg_split('/\s+/', mb_strtolower($description), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $pieces = self::pieces($word);
            foreach (count($pieces) > 1 ? [...$pieces, implode('', $pieces)] : $pieces as $piece) {
                $words[mb_substr($piece, 0, self::LONGEST)] = true;
            }
        }
        foreach ($numbers as $number) {
            $plain = implode('', self::pieces((string) $number));
            for ($from = 0, $long = mb_strlen($plain); $from === 0 && $long > 0 || $long - $from >= self::ENDING; $from++) {
                $words[mb_substr($plain, $from, self::LONGEST)] = true;
            }
        }

        return array_map(strval(...), array_keys($words));
    }

    /** @return list<string> */
    private static function pieces(string $word): array
    {
        return preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($word), -1, PREG_SPLIT_NO_EMPTY);
    }

    /**
     * Parts in which every word is found, in any order.
     *
     * @param  list<array<string,bool>>  $words  for each word: what may stand for it => only as a whole word
     * @param  string|null  $key  the column with the id of the part, when the query is about something else
     */
    public static function find(Builder $query, array $words, ?string $key = null): Builder
    {
        $key ??= $query->qualifyColumn('id');
        $with = self::question($words);
        if ($with === null) {
            return $query->whereRaw('1 = 0');
        }
        // Looked up once, for the count and for the page. A list of numbers is also quicker than a question in a question.
        $ids = (clone $with)->distinct()->limit(self::MANY + 1)->pluck('t.part_id');

        return $ids->count() > self::MANY ? $query->whereIn($key, $with->select('t.part_id')) : $query->whereIntegerInRaw($key, $ids);
    }

    /**
     * Parts with these words (Part::wordsOf) that lie in a branch. Of a common word ("brake") only the first few hundred: sorting
     * tens of thousands to show twenty takes long.
     *
     * @return array{ids:list<int>,all:bool}
     */
    public static function here(array $words, int $branch): array
    {
        $with = self::question($words);
        $ids = $with?->join('stock_levels as sl', 'sl.part_id', '=', 't.part_id')->where('sl.branch_id', $branch)->where('sl.qty_on_hand', '>', 0)
            ->distinct()->limit(self::SOME)->pluck('t.part_id') ?? collect();

        return ['ids' => $ids->all(), 'all' => $ids->count() < self::SOME];
    }

    /**
     * Starts from the word that the fewest parts have, and looks up the others for those parts only.
     */
    private static function question(array $words): ?Question
    {
        $ask = [];
        foreach ($words as $variants) {
            $ways = []; // each way: pieces that must all be there => only as a whole word
            foreach ($variants as $variant => $whole) {
                $pieces = self::pieces((string) $variant);
                if ($pieces === []) {
                    continue;
                }
                $many = count($pieces) > 1; // "a/c", "gd-6", "2.8", "2003-2009": as one word, or each piece
                $joined = implode('', $pieces);
                $ways[] = [[$joined, $whole || ($many && mb_strlen($joined) < 4)]];
                if ($many) {
                    $ways[] = array_map(fn ($p) => [$p, $whole || mb_strlen($p) < 3], $pieces);
                }
            }
            if ($ways !== []) {
                $ask[] = $ways;
            }
        }
        if ($ask === []) {
            return null;
        }
        $starts = fn (array $ways) => function (Question $q) use ($ways) {
            foreach ($ways as $pieces) {
                $q->orWhere(fn (Question $x) => self::is($x, 't.term', ...$pieces[0]));
            }
        };
        $counts = array_map(fn ($ways) => DB::query()->fromSub(DB::table('part_terms as t')->where($starts($ways))->select('t.part_id')->limit(self::FEW + 1), 'c')->count(), $ask);
        $rarest = array_keys($counts, min($counts))[0];

        $with = DB::table('part_terms as t')->where($starts($ask[$rarest]));
        foreach ($ask as $i => $ways) {
            if ($i !== $rarest || max(array_map(count(...), $ways)) > 1) {
                $with->where(self::has($ways));
            }
        }

        return $with;
    }

    /** This part has the word, in one of the ways. */
    private static function has(array $ways): Closure
    {
        return function (Question $q) use ($ways) {
            foreach ($ways as $pieces) {
                $q->orWhere(function (Question $all) use ($pieces) {
                    foreach ($pieces as $piece) {
                        $all->whereExists(fn (Question $x) => self::is($x->selectRaw('1')->from('part_terms as x')->whereColumn('x.part_id', 't.part_id'), 'x.term', ...$piece));
                    }
                });
            }
        };
    }

    private static function is(Question $q, string $column, string $word, bool $whole): Question
    {
        $word = mb_substr($word, 0, self::LONGEST);

        return $whole ? $q->where($column, $word) : $q->where($column, 'like', $word.'%'); // only letters and digits are left in it
    }

    /** The chassis codes in the note of a car it fits: "Chassis KDJ120", "W203, read from ...", "E90, E91". */
    private static function chassis(string $note): string
    {
        if (preg_match('/^Chassis (.+)$/', $note, $m)) {
            return $m[1];
        }
        preg_match_all('/\b[A-Z]{1,4}\d{2,3}[A-Z]{0,2}\b/', $note, $m);

        return implode(' ', $m[0]);
    }

    /** @var array<int,true>|null parts to read once, while a file is loaded */
    private static ?array $waiting = null;

    /** While a file is loaded a part is saved several times: read its words once, many parts together. */
    public static function together(Closure $work): mixed
    {
        if (self::$waiting !== null) {
            return $work();
        }
        self::$waiting = [];
        try {
            return $work();
        } finally {
            self::keepWaiting();
            self::$waiting = null;
        }
    }

    private static function keepWaiting(): void
    {
        [$ids, self::$waiting] = [array_keys(self::$waiting), null];
        try {
            foreach (array_chunk($ids, 500) as $some) {
                self::keep($some);
            }
        } finally {
            self::$waiting = [];
        }
    }

    /** @param  list<int>  $ids */
    public static function keep(array $ids): void
    {
        if ($ids === []) {
            return;
        }
        if (self::$waiting !== null) {
            self::$waiting += array_fill_keys($ids, true);
            if (count(self::$waiting) >= 1000) {
                self::keepWaiting();
            }

            return;
        }
        $others = [];
        foreach (DB::table('part_cross_references')->whereIntegerInRaw('part_id', $ids)->get(['part_id', 'reference_number as n'])
            ->concat(DB::table('approved_suppliers')->whereIntegerInRaw('part_id', $ids)->whereNotNull('supplier_part_number')->get(['part_id', 'supplier_part_number as n'])) as $r) {
            $others[$r->part_id][] = $r->n;
        }
        $names = [];
        foreach (DB::table('part_fitments as f')->join('vehicle_makes as k', 'k.id', '=', 'f.make_id')->leftJoin('vehicle_models as m', 'm.id', '=', 'f.model_id')
            ->whereIntegerInRaw('f.part_id', $ids)->select('f.part_id', 'k.name as make', 'm.name as model', 'f.engine_code', 'f.notes')->distinct()->get() as $f) {
            $names[$f->part_id][implode(' ', array_filter([$f->make, $f->model, $f->engine_code, self::chassis((string) $f->notes)]))] = true;
        }
        $terms = $made = [];
        foreach (DB::table('parts as p')->leftJoin('part_brands as b', 'b.id', '=', 'p.brand_id')->whereIntegerInRaw('p.id', $ids)->get(['p.id', 'p.part_number', 'p.oem_number', 'p.barcode_ean', 'p.barcode_code128', 'p.description', 'b.name as brand']) as $p) {
            $made[] = ['part_id' => $p->id, 'made_at' => now()];
            foreach (self::of(implode(' ', [$p->description, $p->brand, ...array_keys($names[$p->id] ?? [])]), [$p->part_number, $p->oem_number, $p->barcode_ean, $p->barcode_code128, ...$others[$p->id] ?? []]) as $term) {
                $terms[] = ['term' => $term, 'part_id' => $p->id];
            }
        }
        DB::transaction(function () use ($ids, $terms, $made) {
            DB::table('part_terms')->whereIntegerInRaw('part_id', $ids)->delete();
            foreach (array_chunk($terms, 5000) as $some) {
                DB::table('part_terms')->insertOrIgnore($some); // to the database "é" and "e" are the same word
            }
            DB::table('part_words')->upsert($made, ['part_id'], ['made_at']);
        }, 5); // two people who save parts at the same moment may have to wait for each other
    }

    /** Parts that were loaded or changed in bulk, without this class hearing of it. Returns how many. */
    public static function catchUp(): int
    {
        $done = 0;
        $newer = fn (string $table) => fn ($q) => $q->from($table)->whereColumn("{$table}.part_id", 'parts.id')->whereColumn("{$table}.updated_at", '>', 'w.made_at');
        DB::table('parts')->leftJoin('part_words as w', 'w.part_id', '=', 'parts.id')
            ->where(fn ($q) => $q->whereNull('w.part_id')->orWhereColumn('parts.updated_at', '>', 'w.made_at')->orWhereExists($newer('part_cross_references'))->orWhereExists($newer('approved_suppliers'))->orWhereExists($newer('part_fitments'))
                ->orWhereExists(fn ($q) => $q->from('part_brands')->whereColumn('part_brands.id', 'parts.brand_id')->whereColumn('part_brands.updated_at', '>', 'w.made_at')))
            ->select('parts.id')->orderBy('parts.id')->chunkById(500, function ($some) use (&$done) {
                self::keep($some->pluck('id')->all());
                $done += count($some);
            }, 'parts.id', 'id');

        return $done;
    }
}
