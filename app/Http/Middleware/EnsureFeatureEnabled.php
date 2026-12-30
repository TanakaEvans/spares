<?php

namespace App\Http\Middleware;

use App\Services\BranchContext;
use App\Services\FeatureService;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** A screen this business does not use answers with a plain "This is switched off" page. */
class EnsureFeatureEnabled
{
    public function __construct(private readonly FeatureService $features, private readonly BranchContext $branches) {}

    public function handle(Request $request, Closure $next): Response
    {
        $name = $request->route()?->getName();
        if (! $name || ! $request->user() || $this->features->routeOpen($name, $this->branches->forFeatures())) {
            return $next($request);
        }
        $label = config('features')[$this->features->forRoute($name)]['label'];

        return $request->expectsJson() && ! $request->inertia()
            ? response()->json(['message' => "This is switched off: {$label}."], 403)
            : Inertia::render('System/SwitchedOff', ['label' => $label])->toResponse($request)->setStatusCode(403);
    }
}
