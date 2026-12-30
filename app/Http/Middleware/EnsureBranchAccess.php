<?php

namespace App\Http\Middleware;

use App\Services\BranchContext;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Nobody opens or writes in a branch where they do not work, whatever address they type. */
class EnsureBranchAccess
{
    public function __construct(private readonly BranchContext $branches) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() || ($mine = $this->branches->reachable()) === null) {
            return $next($request);
        }
        foreach ($request->route()?->parameters() ?? [] as $model) {
            if (is_object($model) && method_exists($model, 'branchIds') && ($of = $model->branchIds()) !== [] && array_intersect($of, $mine) === []) {
                return $this->refuse($request);
            }
        }
        foreach (['branch_id', 'from_branch_id'] as $field) {
            $asked = $request->input($field);
            if (is_scalar($asked) && (int) $asked > 0 && ! in_array((int) $asked, $mine, true)) {
                return $this->refuse($request);
            }
        }

        return $next($request);
    }

    private function refuse(Request $request): Response
    {
        if ($request->expectsJson() && ! $request->inertia()) {
            return response()->json(['message' => 'This belongs to a branch where you do not work.'], 403);
        }

        return Inertia::render('Auth/Unauthorized', ['routeDescription' => 'Work of another branch'])->toResponse($request)->setStatusCode(403);
    }
}
