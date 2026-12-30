<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** The same order sent twice, because the first answer was lost, is made once (10.16). */
class ApiOnce
{
    public function handle(Request $request, Closure $next): Response
    {
        $once = (string) $request->header('Idempotency-Key');
        if ($once === '' || strlen($once) > 100) {
            return ApiAccess::no('no_idempotency_key', 'Send an Idempotency-Key of at most 100 characters: your own number for this order, invoice or payment.', 400);
        }
        $key = $request->attributes->get('api_key')->id;
        $asked = hash('sha256', $request->path().'|'.$request->getContent());
        DB::beginTransaction();
        try {
            // A second one at the same moment waits here until the first is finished.
            if (DB::table('api_answers')->insertOrIgnore(['api_key_id' => $key, 'once' => $once, 'asked' => $asked, 'created_at' => now()]) === 0) {
                $before = DB::table('api_answers')->where('api_key_id', $key)->where('once', $once)->lockForUpdate()->first();
                DB::commit();

                return $before->asked !== $asked ? ApiAccess::no('idempotency_key_used', 'This Idempotency-Key was used for something else.', 409)
                    : response()->json(json_decode($before->answer), $before->status, ['Idempotent-Replay' => 'true']);
            }
            $answer = $next($request);
            if ($answer->getStatusCode() >= 300) {
                DB::rollBack(); // nothing was made: the same key may try again

                return $answer;
            }
            DB::table('api_answers')->where('api_key_id', $key)->where('once', $once)->update(['status' => $answer->getStatusCode(), 'answer' => $answer->getContent()]);
            DB::commit();

            return $answer;
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }
}
