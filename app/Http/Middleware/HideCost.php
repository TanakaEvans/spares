<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cost and profit leave the server only for somebody who may see them
 * (permission see.cost). Done here, on what is sent, so a new screen is covered
 * without anybody remembering. Buying screens are left alone: whoever may order
 * parts must see what they cost.
 */
class HideCost
{
    public const FIELDS = ['cost', 'avco', 'average_cost', 'unit_cost', 'cost_price', 'cost_rate', 'suggested_cost', 'total_cost', 'cost_total', 'stock_value', 'stockValue', 'totalValue',
        'line_value', 'estimated_cost', 'estimated_total', 'net_value', 'margin', 'margin_pct', 'markup', 'markup_pct', 'min_markup', 'min_markup_pct', 'cost_from', 'cost_to', 'profit', 'profit_pct', 'gross_profit', 'gl_1310', 'labour_cost', 'parts_cost', 'variance_value', 'total_value', 'spare_value', 'dead_value'];

    /** @var array<string, int> */
    private array $fields = [];

    private const HEADINGS = '/cost|average|margin|profit|mark-?up|^(stock )?value\b/i';

    /** Who only asks for parts does not see what they cost. */
    private const ASKING = 'purchasing.requisitions.';

    private const BUYING = ['purchasing.', 'suppliers.', 'finance.', 'imports.', 'inventory.reorder.'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! self::hides($request)) {
            return $response;
        }
        // On stock screens a plain "value" is what the stock cost.
        // On labels a "value" is the barcode and a "margin" is the edge of the paper.
        $this->fields = array_flip(match (true) {
            $request->routeIs('inventory.labels.*') => array_diff(self::FIELDS, ['margin']),
            $request->routeIs('inventory.*', 'reports.inventory.*') => [...self::FIELDS, 'value'],
            default => self::FIELDS,
        });
        if ($response instanceof JsonResponse) {
            return $response->setData($this->clean($response->getData()));
        }
        $html = $response->headers->get('Content-Type');
        if ($request->isMethod('GET') && str_contains((string) $html, 'text/html') && is_string($body = $response->getContent())) {
            $view = $response->getOriginalContent();
            $response->setContent(preg_replace_callback('/data-page="([^"]*)"/', function (array $m) use (&$view) {
                $page = json_decode(html_entity_decode($m[1], ENT_QUOTES));

                if ($page === null) {
                    return $m[0];
                }
                $json = json_encode($this->clean($page));
                if ($view instanceof View) {
                    $view->with('page', json_decode($json, true));
                }

                return 'data-page="'.htmlspecialchars($json, ENT_QUOTES).'"';
            }, $body, 1));
            $response->original = $view; // what the answer was made from, now without the cost
        }

        return $response;
    }

    public static function hides(?Request $request): bool
    {
        $user = $request?->user();
        $route = (string) $request?->route()?->getName();

        return $user instanceof User && ! str_starts_with($route, 'platform.')
            && (str_starts_with($route, self::ASKING) || ! collect(self::BUYING)->contains(fn ($p) => str_starts_with($route, $p))) && ! $user->mayUse('see.cost');
    }

    /** Lists sent as a file: the columns are taken out. */
    public static function columns(array $headers, iterable $rows): array
    {
        if (! self::hides(request())) {
            return [$headers, $rows];
        }
        $keep = array_keys(array_filter($headers, fn ($h) => ! preg_match(self::HEADINGS, (string) $h)));

        return [array_values(array_intersect_key($headers, array_flip($keep))), (function () use ($rows, $keep) {
            foreach ($rows as $row) {
                yield array_map(fn ($i) => $row[$i] ?? null, $keep);
            }
        })()];
    }

    /** Objects stay objects, so an empty one does not turn into a list on the way. */
    private function clean(mixed $data): mixed
    {
        if (is_array($data)) {
            return array_map($this->clean(...), $data);
        }
        if ($data instanceof \stdClass) {
            foreach (get_object_vars($data) as $key => $value) {
                $data->{$key} = isset($this->fields[$key]) && ! is_bool($value) ? null : $this->clean($value);
            }
        }

        return $data;
    }
}
