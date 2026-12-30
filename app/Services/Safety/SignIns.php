<?php

namespace App\Services\Safety;

use App\Models\SignIn;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\IpUtils;

/** Where people are signed in, for how long, and from which addresses they may do head-office work (10.17). */
class SignIns
{
    public const KEY = 'sign_in';

    public function __construct(private readonly SettingsService $settings) {}

    public function begin(User $user, Request $request): void
    {
        $here = SignIn::create(['user_id' => $user->id, 'ip' => $request->ip(), 'device' => self::device((string) $request->userAgent()), 'work_account' => (bool) $request->session()->pull('work_account.used'), 'seen_at' => now()]);
        $request->session()->put(self::KEY, $here->id);
        $most = (int) $this->settings->get('security.most_places');
        if ($most > 0 && ! $user->is_support) {
            $old = SignIn::where('user_id', $user->id)->whereNull('ended_at')->orderByDesc('id')->skip($most)->take(1000)->pluck('id');
            SignIn::whereIn('id', $old)->update(['ended_at' => now(), 'ended_why' => 'too many places']);
        }
    }

    public function here(Request $request): ?SignIn
    {
        $id = $request->hasSession() ? $request->session()->get(self::KEY) : null;

        return $id ? SignIn::find($id) : null;
    }

    /** @return string|null why this sign-in is over */
    public function over(SignIn $here, bool $working): ?string
    {
        if ($here->ended_at) {
            return $here->ended_why === 'too many places' ? 'You signed in somewhere else, so you are signed out here.' : 'You are signed out here.';
        }
        $idle = (int) $this->settings->get('security.idle_minutes');
        if ($idle > 0 && $here->seen_at->lt(now()->subMinutes($idle))) {
            $here->update(['ended_at' => now(), 'ended_why' => 'no work']);

            return "Signed out after {$idle} minutes without work.";
        }
        if ($working && $here->seen_at->lt(now()->subMinute())) {
            $here->update(['seen_at' => now()]);
        }

        return null;
    }

    public function end(SignIn $one, string $why): void
    {
        $one->update(['ended_at' => $one->ended_at ?? now(), 'ended_why' => $one->ended_why ?? $why]);
    }

    /** @return Collection<int, SignIn> */
    public function of(User $user): Collection
    {
        $alive = now()->subMinutes((int) config('session.lifetime'));

        return SignIn::where('user_id', $user->id)->whereNull('ended_at')->where('seen_at', '>=', $alive)->latest('seen_at')->get();
    }

    /** Must this person connect a phone first? */
    public function needsPhone(User $user, ?SignIn $here): bool
    {
        $for = $this->settings->get('security.two_step_for');
        if ($for === 'nobody' || $user->is_support || $user->two_factor_confirmed_at || $here?->work_account) {
            return false;
        }

        return $for === 'everybody' || collect(config('safety.runs_the_business'))->contains(fn ($r) => $user->mayUse($r));
    }

    /** @return list<string> */
    public static function addresses(?string $text): array
    {
        return array_values(array_filter(preg_split('/[\s,;]+/', (string) $text)));
    }

    public static function isAddress(string $one): bool
    {
        [$ip, $size] = [...explode('/', $one, 2), null];

        return filter_var($ip, FILTER_VALIDATE_IP) !== false && ($size === null || (ctype_digit($size) && $size >= 1 && $size <= (str_contains($ip, ':') ? 128 : 32)));
    }

    /** May this screen be opened from this address? */
    public function placeAllowed(string $route, ?string $ip): bool
    {
        $list = self::addresses($this->settings->get('security.office_addresses'));
        if ($list === [] || IpUtils::checkIp((string) $ip, $list)) {
            return true;
        }
        $in = fn (string $which) => collect(config("safety.{$which}"))->contains(fn ($p) => fnmatch($p, $route));

        return ! $in('office_screens') || $in('office_screens_open');
    }

    private static function device(string $agent): string
    {
        $on = match (true) {
            str_contains($agent, 'iPhone') => 'iPhone', str_contains($agent, 'iPad') => 'iPad', str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'Windows') => 'Windows', str_contains($agent, 'Mac OS') => 'Mac', str_contains($agent, 'Linux') => 'Linux', default => 'Another device',
        };
        $with = match (true) {
            str_contains($agent, 'Edg') => 'Edge', str_contains($agent, 'Firefox') => 'Firefox', str_contains($agent, 'Chrome') => 'Chrome', str_contains($agent, 'Safari') => 'Safari', default => null,
        };

        return $with ? "{$on}, {$with}" : $on;
    }
}
