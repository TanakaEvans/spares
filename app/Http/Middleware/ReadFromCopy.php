<?php

namespace App\Http\Middleware;

use App\Services\ReadCopy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Heavy reports are read from the copy of the database, so that they never slow down the till. */
class ReadFromCopy
{
    public function __construct(private readonly ReadCopy $copy) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') || ! $request->routeIs(config('ops.read_copy')) || ! $this->copy->use()) {
            return $next($request);
        }
        try {
            $response = $next($request);
            $response->headers->set('X-Read-From', 'copy');

            return $response;
        } finally {
            $this->copy->stop();
        }
    }
}
