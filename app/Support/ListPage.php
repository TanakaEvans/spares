<?php

namespace App\Support;

use App\Http\Controllers\Concerns\ListQuery;
use App\Http\Middleware\HideCost;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A list with nothing special about it: a work list or a report. The screen is ListPage.jsx, the file for
 * Excel has the same rows. A column is made with col(); a link column finds its id in `{key}_id`.
 */
final class ListPage
{
    use ListQuery;

    /** Rows in one file. */
    private const MOST = 5000;

    private const FILES = ['csv', 'xlsx', 'pdf'];

    /** @param  string  $type  text, link, date, time, number, money, percent or status */
    public static function col(string $key, string $label, string $type = 'text', ?string $link = null, ?string $sort = null): array
    {
        return array_filter(['key' => $key, 'label' => $label, 'type' => $link ? 'link' : $type, 'link' => $link, 'sortable' => $sort ? $key : null, 'column' => $sort, 'mono' => $link !== null && str_ends_with($key, 'number')]);
    }

    /**
     * @param  Builder|Collection|array  $rows  a query (pages, search, sort) or rows that are ready
     * @param  array{map?:Closure, searchable?:list<string>, search?:string, date?:string, dates?:bool, sort?:array<string,string>, empty?:string, tiles?:list<array>, buttons?:list<array>, note?:string, filters?:array, pick?:array}  $more
     */
    public static function show(Request $request, string $menu, array $columns, Builder|Collection|array $rows, array $more = []): Response|HttpResponse
    {
        // A column somebody may not see is left out, not shown empty.
        if (HideCost::hides($request)) {
            $columns = array_values(array_filter($columns, fn ($c) => ! in_array($c['key'], HideCost::FIELDS, true)));
        }
        $list = new self;
        $map = $more['map'] ?? fn ($r) => $r;
        $pages = null;
        if ($rows instanceof Builder) {
            if ($more['dates'] ?? false) {
                // The report chose its own days: do not limit them twice.
                unset($more['date']);
            }
            $query = $list->listApply($rows, $request, array_filter([
                'searchable' => $more['searchable'] ?? [], 'dateColumn' => $more['date'] ?? null, 'defaultSort' => $more['sort'] ?? null,
                'sortable' => collect($columns)->filter(fn ($c) => isset($c['column']))->pluck('column', 'key')->all(),
            ]));
            if (in_array($request->query('format'), self::FILES, true)) {
                return self::file($request, $columns, $query->limit(self::MOST)->get()->map($map));
            }
            $pages = $query->pages(25)->withQueryString()->through($map);
        } else {
            $rows = collect($rows)->map($map)->values();
            if (in_array($request->query('format'), self::FILES, true)) {
                return self::file($request, $columns, $rows);
            }
        }

        return Inertia::render('ListPage', [
            'menu' => $menu, 'columns' => array_map(fn ($c) => array_diff_key($c, ['column' => 1]), $columns),
            'rows' => $pages ? $pages->items() : $rows, 'pages' => $pages,
            'filters' => $list->listFilters($request, array_keys($more['filters'] ?? [])) + ($more['filters'] ?? []),
            'search' => ($more['searchable'] ?? []) ? ($more['search'] ?? 'Search…') : null, 'dates' => isset($more['date']) || ($more['dates'] ?? false),
        ] + array_intersect_key($more, array_flip(['tiles', 'buttons', 'note', 'empty', 'pick', 'picks'])));
    }

    /** The days of a report: what was chosen, or this month. @return array{0:string,1:string} */
    public static function days(Request $request): array
    {
        $day = function (string $key, Carbon $else) use ($request): string {
            try {
                return ($request->filled($key) ? Carbon::parse($request->string($key)->toString()) : $else)->toDateString();
            } catch (\Throwable) {
                return $else->toDateString();
            }
        };

        return [$day('date_from', now()->startOfMonth()), $day('date_to', now())];
    }

    private static function file(Request $request, array $columns, Collection $rows): HttpResponse
    {
        $columns = array_values(array_filter($columns, fn ($c) => $c['label'] !== ''));

        $name = (string) $request->route()->getName();

        return ListExport::respond($request, str_replace('.', '-', $name).'-'.now()->toDateString(), Str::headline(str_replace(['.index', '.'], ['', ' '], $name)),
            array_column($columns, 'label'), $rows->map(fn ($r) => array_map(fn ($c) => $r[$c['key']] ?? '', $columns)));
    }
}
