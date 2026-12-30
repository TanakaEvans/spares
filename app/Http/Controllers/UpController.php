<?php

namespace App\Http\Controllers;

use App\Services\Watch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** For programs that watch: no session, no sign-in, nothing about the shop's work. */
class UpController extends Controller
{
    /** Does this shop answer, with its own database? */
    public function shop(): Response
    {
        abort_if(config('tenancy.enabled') && ! tenant(), 404);
        DB::table('companies')->exists();

        return response('ok')->header('Cache-Control', 'no-store');
    }

    public function deep(Request $request, Watch $watch): JsonResponse
    {
        $key = (string) config('ops.monitor_key');
        abort_unless($key !== '' && hash_equals($key, (string) ($request->bearerToken() ?? $request->query('key'))) && ! tenant(), 404);
        $said = $watch->look();

        return response()->json($said, $said['ok'] ? 200 : 503)->header('Cache-Control', 'no-store');
    }
}
