<?php

namespace App\Platform\Services;

use App\Platform\Exceptions\RefusedException;
use App\Models\Role;
use App\Models\User;
use App\Platform\Models\Business;
use App\Platform\Models\PlatformUser;
use App\Platform\Models\SupportVisit;
use App\Services\AuditLogService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Going into a shop to help. Only with the owner's yes, only for the hours the
 * owner chose, and everything is written in the shop's own list of changes.
 */
class SupportService
{
    public function __construct(private readonly PlatformRules $rules, private readonly SubscriptionService $subscriptions) {}

    public function ask(Business $business, PlatformUser $by, string $reason): SupportVisit
    {
        return SupportVisit::create(['business_id' => $business->id, 'platform_user_id' => $by->id, 'reason' => $reason, 'status' => 'asked']);
    }

    /** The owner says yes, to a request or by themselves. */
    public function allow(Business $business, string $owner, int $hours, ?SupportVisit $asked = null): SupportVisit
    {
        $hours = max(1, min($hours, $this->rules->int('support_hours', $this->subscriptions->for($business->id))));
        $visit = $asked ?? new SupportVisit(['business_id' => $business->id]);
        if ($visit->business_id !== $business->id || ($asked && $asked->status !== 'asked')) {
            throw new RefusedException('This request is no longer open.');
        }
        $visit->fill(['status' => 'allowed', 'hours' => $hours, 'decided_by' => $owner, 'expires_at' => now()->addHours($hours)])->save();

        return $visit;
    }

    public function refuse(SupportVisit $visit, string $owner): void
    {
        $visit->update(['status' => 'refused', 'decided_by' => $owner]);
    }

    /** A way in for one person, once, within two minutes. */
    public function door(Business $business, PlatformUser $by): string
    {
        $visit = SupportVisit::where('business_id', $business->id)->where('status', 'allowed')->where('expires_at', '>', now())
            ->where(fn ($q) => $q->whereNull('platform_user_id')->orWhere('platform_user_id', $by->id))->latest('id')->first();
        if (! $visit) {
            throw new RefusedException('The owner has not let us in.');
        }
        $token = Str::random(48);
        $visit->update(['entry_hash' => hash('sha256', $token), 'entry_expires_at' => now()->addMinutes(2), 'entered_by' => $by->id]);

        return $business->url("/support/enter/{$token}");
    }

    /** At the shop's address: sign the visitor in. */
    public function enter(string $token): ?SupportVisit
    {
        $visit = DB::connection('central')->transaction(function () use ($token) {
            $visit = SupportVisit::where('entry_hash', hash('sha256', $token))->where('entry_expires_at', '>', now())->lockForUpdate()->first();
            if (! $visit || $visit->business_id !== tenant()?->getTenantKey() || ! $visit->isOpen()) {
                return null;
            }
            $visit->update(['entry_hash' => null, 'entered_at' => $visit->entered_at ?? now()]);

            return $visit;
        });
        if (! $visit) {
            return null;
        }
        $user = User::updateOrCreate(['username' => 'sparespro.support'], [
            'name' => "SparesPro help ({$visit->visitor->name})", 'email' => 'support@'.config('tenancy.base_domain'), 'password' => Str::random(60), 'status' => 'active',
        ]);
        $user->forceFill(['is_support' => true, 'password_changed_at' => now()])->save(); // nobody types this password
        $user->roles()->syncWithoutDetaching([Role::where('name', 'Superuser')->value('id')]);
        Auth::login($user);
        request()->session()->regenerate();
        request()->session()->put('support_visit', $visit->id);
        app(AuditLogService::class)->record('support.entered', null, null, ['until' => $visit->expires_at->toDateTimeString(), 'allowed_by' => $visit->decided_by], $user->name, $user->id);

        return $visit;
    }

    public function end(SupportVisit $visit): void
    {
        $visit->update(['status' => 'ended', 'entry_hash' => null]);
        if ($visit->entered_at) {
            Business::find($visit->business_id)?->within(function () {
                User::where('is_support', true)->update(['status' => 'inactive']);
                app(AuditLogService::class)->record('support.left', null, null, null, 'SparesPro help');
            });
        }
    }
}
