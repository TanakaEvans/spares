<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use App\Services\EntitlementService;
use App\Services\FeatureService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/** Another program at the door: is its key good, may it do this, and not too often (10.16). */
class ApiAccess
{
    public function __construct(private readonly FeatureService $features, private readonly EntitlementService $entitlements) {}

    public function handle(Request $request, Closure $next, ?string $scope = null): Response
    {
        $request->headers->set('Accept', 'application/json');
        $door = 'api-door:'.(tenant()?->getTenantKey() ?? '').':'.$request->ip();
        $key = $request->bearerToken() ? ApiKey::with('user')->where('hash', hash('sha256', $request->bearerToken()))->first() : null;
        if (! $key?->works() || ! $this->features->enabled('business.connections')) {
            if (RateLimiter::tooManyAttempts($door, 30)) { // a good key from the same place goes on working
                return self::no('too_many_calls', 'Too many wrong keys. Wait a minute.', 429, ['Retry-After' => RateLimiter::availableIn($door)]);
            }
            RateLimiter::hit($door);

            return self::no('no_key', 'This key is not known, or it is stopped.', 401);
        }
        $meter = "api-key:{$key->hash}";
        $free = RateLimiter::remaining($meter, $key->per_minute);
        $head = ['X-RateLimit-Limit' => $key->per_minute, 'X-RateLimit-Remaining' => max(0, $free - 1)];
        if ($free <= 0) {
            $this->count($key, true);

            return self::no('too_many_calls', "This key may call {$key->per_minute} times a minute.", 429, $head + ['Retry-After' => RateLimiter::availableIn($meter)]);
        }
        RateLimiter::hit($meter);

        $status = $this->entitlements->status();
        $stop = match (true) {
            $scope !== null && ! $key->may($scope) => self::no('not_allowed', "This key may not do this ({$scope}).", 403),
            $status === 'closed', in_array($status, ['limited', 'paused'], true) && ! $request->isMethodSafe() => self::no('shop_stopped', 'This shop may only be read until its SparesPro invoice is paid.', 403),
            $key->branches() === [] => self::no('not_allowed', 'None of the branches of this key is open.', 403),
            default => null,
        };
        if ($stop === null) {
            Auth::setUser($key->user); // it works in the name of this person
            $request->attributes->set('api_key', $key);
            $stop = $next($request);
        }
        $this->count($key, $stop->getStatusCode() >= 400);
        foreach ($head as $name => $value) {
            $stop->headers->set($name, (string) $value);
        }

        return $stop;
    }

    public static function no(string $error, string $words, int $status, array $headers = []): JsonResponse
    {
        return response()->json(['error' => ['code' => $error, 'message' => $words]], $status, $headers);
    }

    private function count(ApiKey $key, bool $refused): void
    {
        DB::table('api_days')->insertOrIgnore(['api_key_id' => $key->id, 'day' => today()->toDateString()]);
        DB::table('api_days')->where('api_key_id', $key->id)->onDay('day', today())->incrementEach(['calls' => 1, 'refused' => $refused ? 1 : 0]);
        if (! $key->last_used_at || $key->last_used_at->lt(now()->subMinute())) {
            ApiKey::whereKey($key->id)->update(['last_used_at' => now()]);
        }
    }
}
