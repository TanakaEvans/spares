<?php

namespace App\Services\Portal;

use App\Exceptions\PortalException;
use App\Models\Customer;
use App\Models\PortalUser;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Who of our customers may log in to the portal, and how they get in. */
class PortalAccounts
{
    public const WRONG = 'This name and password do not belong together.';

    public function __construct(private readonly SettingsService $settings, private readonly AuditLogService $audit) {}

    /** An email address in small letters, or a cell number written in one way: 082 111 2222 and +27 82 111 2222 are the same. */
    public function login(string $typed): string
    {
        $typed = mb_strtolower(trim($typed));
        if (str_contains($typed, '@')) {
            return $typed;
        }
        $digits = preg_replace('/\D/', '', $typed);

        return match (true) {
            str_starts_with($digits, '00') => substr($digits, 2),
            str_starts_with($digits, '0') => $this->settings->get('money.phone_country_code').substr($digits, 1),
            default => $digits,
        };
    }

    /** @return array{0: PortalUser, 1: string} the person and the link to give them */
    public function invite(Customer $customer, string $name, string $login, int $branchId, User $by): array
    {
        if ($customer->is_walk_in || ! $customer->is_active) {
            throw new PortalException('Only a customer with an account can order online.');
        }
        $login = $this->login($login);
        if (! filter_var($login, FILTER_VALIDATE_EMAIL) && ! preg_match('/^\d{10,15}$/', $login)) {
            throw new PortalException('Type an email address or a cell number.');
        }
        if (PortalUser::where('login', $login)->exists()) {
            throw new PortalException('Somebody with this email address or cell number has access already.');
        }
        $person = PortalUser::create(['customer_id' => $customer->id, 'branch_id' => $branchId, 'name' => $name, 'login' => $login, 'is_active' => true, 'invited_by' => $by->id]);
        $this->audit->record('portal.access_given', $person, null, ['customer' => $customer->name], userId: $by->id);

        return [$person, $this->link($person)];
    }

    /** A new link: the old password and every open page stop working. */
    public function link(PortalUser $person): string
    {
        $token = Str::random(48);
        $person->forceFill(['link_hash' => hash('sha256', $token), 'link_until' => now()->addDays((int) $this->settings->get('portal.link_days')), 'password' => null, 'signed_out_at' => now(), 'is_active' => true, 'locked_at' => null, 'failed_attempts' => 0])->save();

        return route('portal.welcome', $token);
    }

    public function byLink(string $token): ?PortalUser
    {
        $person = PortalUser::where('link_hash', hash('sha256', $token))->where('link_until', '>', now())->first();

        return $person?->welcome() ? $person : null;
    }

    public function choosePassword(PortalUser $person, string $password): void
    {
        $person->update(['password' => $password, 'link_hash' => null, 'link_until' => null]);
        $this->audit->record('portal.password_chosen', $person);
    }

    public function switchOff(PortalUser $person, User $by): void
    {
        $person->update(['is_active' => false, 'signed_out_at' => now(), 'link_hash' => null]);
        $this->audit->record('portal.access_stopped', $person, userId: $by->id);
    }

    /** @throws PortalException with what to tell the person */
    public function check(string $login, string $password): PortalUser
    {
        $person = PortalUser::with('customer')->where('login', $this->login($login))->first();
        $minutes = (int) $this->settings->get('security.lockout_minutes');
        if ($person?->locked_at?->copy()->addMinutes($minutes)->isFuture()) {
            throw new PortalException("Too many wrong tries. Wait {$minutes} minutes, or ask us for a new link.");
        }
        if ($person?->locked_at) {
            $person->update(['locked_at' => null, 'failed_attempts' => 0]);
        }
        // An unknown name takes as long as a wrong password, so nobody can find out who is a customer.
        $right = Hash::check($password, $person?->password ?? Hash::make(Str::random(8)));
        if (! $person?->password || ! $right) {
            $this->failed($person);
            throw new PortalException(self::WRONG);
        }
        if (! $person->welcome()) {
            throw new PortalException('Your access has been stopped. Please call us.');
        }
        $person->update(['failed_attempts' => 0]);

        return $person;
    }

    private function failed(?PortalUser $person): void
    {
        $person?->increment('failed_attempts');
        if ($person && $person->failed_attempts >= (int) $this->settings->get('security.max_failed_attempts')) {
            $person->update(['locked_at' => now()]);
            $this->audit->record('portal.locked', $person, null, ['failed_attempts' => $person->failed_attempts], 'Locked after too many wrong passwords');
        }
    }
}
