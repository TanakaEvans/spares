<?php

namespace App\Platform\Services;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Expense;
use App\Models\LoginLink;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\SalesDocument;
use App\Models\Setting;
use App\Models\User;
use App\Platform\Exceptions\RefusedException;
use App\Platform\Models\Business;
use App\Services\LoginLinkService;
use App\Services\PracticeData;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * A practice shop: a business of its own with made-up data, so nothing done
 * there can reach the real books. It costs nothing and sends no emails.
 */
class PracticeService
{
    public function __construct(private readonly ProvisionBusiness $provision, private readonly PracticeData $data, private readonly LoginLinkService $links, private readonly PlatformRules $rules) {}

    /** @return string the address where this person is let in, once, within two minutes */
    public function open(Business $shop, User $person): string
    {
        if ($shop->practice_of) {
            throw new RefusedException($shop->is_copy ? 'This is your test copy.' : 'You are in the practice shop already.');
        }
        $practice = Business::where('practice_of', $shop->id)->where('is_copy', false)->first() ?? $this->make($shop);
        if ($practice->status !== 'active') {
            throw new RefusedException('The practice shop is being made. Try again in a minute.');
        }
        $who = $person->only(['name', 'email', 'username']) + ['roles' => $person->roles()->pluck('name')->all()];
        $token = $practice->within(fn () => $this->links->create($this->person($who), now()->addMinutes(2)));

        return $practice->url("/support/practice/{$token}");
    }

    /** At the practice address: sign the person in. */
    public function enter(string $token): bool
    {
        $link = tenant()?->practice_of ? $this->links->find($token) : null;
        // Of two presses at the same moment only one uses the link up.
        if (! $link || LoginLink::whereKey($link->id)->whereNull('used_at')->update(['used_at' => now()]) !== 1) {
            return false;
        }
        tenant()->update(['practised_at' => now()]);
        Auth::login($link->user);
        request()->session()->regenerate();

        return true;
    }

    /** Throw the practice shop away; the next press makes a fresh one. */
    public function clear(Business $shop): void
    {
        if ($practice = Business::where('practice_of', $shop->id)->where('is_copy', false)->first()) {
            $this->provision->erase($practice);
            tenancy()->initialize($shop); // erasing left every shop; the request goes on in this one
        }
    }

    /** Practice shops nobody opened for a while. The next press makes a fresh one. */
    public function removeUnused(): int
    {
        $before = now()->subDays((int) $this->rules->get('practice_days'));
        $old = Business::whereNotNull('practice_of')->where('is_copy', false)->where('created_at', '<', $before)
            ->where(fn ($q) => $q->whereNull('practised_at')->orWhere('practised_at', '<', $before))->get();
        foreach ($old as $practice) {
            $this->provision->erase($practice);
        }

        return $old->count();
    }

    /** @return array{home:string,tasks:list<array{label:string,route:string,done:bool}>} */
    public function props(Business $practice): array
    {
        return [
            'home' => Business::find($practice->practice_of)?->url('/dashboard') ?? '/',
            'copied_at' => $practice->copied_at?->toIso8601String(),
            'tasks' => $practice->is_copy ? [] : [
                ['label' => 'Sell something', 'route' => 'sales.pos', 'done' => SalesDocument::where('document_type', 'invoice')->exists()],
                ['label' => 'Order from a supplier', 'route' => 'purchasing.orders.create', 'done' => PurchaseOrder::exists()],
                ['label' => 'Write down an expense', 'route' => 'finance.expenses.create', 'done' => Expense::exists()],
            ],
        ];
    }

    private function make(Business $shop): Business
    {
        // What the shop does is copied, so the practice shop has the same menus. Nothing else is.
        $rows = Setting::where(fn ($q) => $q->where('key', 'like', 'feature.%')->orWhere('key', 'business.type'))->whereNull('branch_id')->get(['key', 'value'])->toArray();
        try {
            $practice = $this->provision->create(['name' => 'PRACTICE '.Str::limit($shop->name, 60, ''), 'slug' => Str::limit($shop->slug, 27, '').'-practice', 'owner_name' => 'Practice',
                'owner_email' => 'practice@example.invalid', 'practice_of' => $shop->id, 'status' => 'creating'])['business'];
        } catch (UniqueConstraintViolationException) {
            throw new RefusedException('The practice shop is being made. Try again in a minute.');
        }
        try {
            $practice->within(function () use ($rows) {
                foreach ($rows as $row) {
                    Setting::updateOrCreate(['key' => $row['key'], 'branch_id' => null], ['value' => $row['value']]);
                }
                Cache::flush();
                Company::firstOrFail()->update(['vat_number' => 'PRACTICE', 'address' => 'Not a real shop']);
                $this->data->fill();
            });
        } catch (\Throwable $e) {
            $this->provision->erase($practice);
            throw $e;
        }
        $practice->update(['status' => 'active']);

        return $practice;
    }

    /** The same person with the same rights, without a password anybody knows. */
    private function person(array $who): User
    {
        $user = User::updateOrCreate(['username' => $who['username']], ['name' => $who['name'], 'email' => $who['email'], 'status' => 'active', 'password' => Str::random(60)]);
        $user->forceFill(['password_changed_at' => now(), 'password_expires_at' => null])->save();
        $roles = Role::whereIn('name', $who['roles'])->pluck('id');
        $user->roles()->sync($roles->isNotEmpty() ? $roles : Role::where('name', 'Cashier')->pluck('id'));
        $user->branches()->syncWithoutDetaching(Branch::where('is_main_branch', true)->pluck('id'));

        return $user;
    }
}
