<?php

namespace Tests\Feature;

use App\Http\Middleware\EnforceRoutePermission;
use App\Models\Role;
use App\Models\SystemRoute;
use App\Models\User;
use App\Services\PermissionList;
use App\Services\PermissionUpdater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\SetsUpAnOffice;
use Tests\TestCase;

/** Logins, roles in plain words, and who may give what to whom. */
class PeopleTest extends TestCase
{
    use RefreshDatabase, SetsUpAnOffice;

    private function newPerson(string $role, array $more = []): array
    {
        return $more + ['name' => 'Thandi Nkosi', 'email' => null, 'username' => null, 'role_id' => Role::where('name', $role)->value('id'), 'branches' => [$this->north->id], 'home' => $this->north->id, 'how' => 'password'];
    }

    public function test_somebody_without_email_gets_a_first_password_and_must_choose_their_own(): void
    {
        $this->actingAs($this->owner)->post(route('auth.users.store'), $this->newPerson('Cashier'))->assertSessionHasNoErrors();
        $user = User::where('username', 'thandi')->sole();
        $invite = session('invite');
        $this->assertTrue(Hash::check($invite['password'], $user->password));
        $this->assertStringNotContainsStringIgnoringCase('nkosi', $invite['password']);
        $this->post(route('logout'));

        $this->post(route('login'), ['username' => 'thandi', 'login' => 'thandi', 'email' => 'thandi', 'password' => $invite['password']]);
        $this->assertAuthenticatedAs($user);
        $this->get(route('sales.pos'))->assertRedirect(route('password.change'));
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_a_link_lets_them_choose_a_password_once(): void
    {
        $this->actingAs($this->owner)->post(route('auth.users.store'), $this->newPerson('Cashier', ['how' => 'link']))->assertSessionHasNoErrors();
        $link = session('invite')['link'];
        $this->post(route('logout'));
        $this->get($link)->assertOk();
        $this->post($link, ['password' => 'My-own-pass-9', 'password_confirmation' => 'My-own-pass-9'])->assertRedirect();
        $this->assertTrue(Hash::check('My-own-pass-9', User::where('username', 'thandi')->value('password')));
        $this->post(route('logout'));
        $this->assertNotSame(200, $this->post($link, ['password' => 'Second-try-99', 'password_confirmation' => 'Second-try-99'])->status());
        $this->assertTrue(Hash::check('My-own-pass-9', User::where('username', 'thandi')->value('password')));
    }

    public function test_nobody_gives_or_changes_more_than_they_have(): void
    {
        $manager = $this->person('Manager');
        $this->actingAs($manager)->post(route('auth.users.store'), $this->newPerson('Superuser'));
        $this->assertDatabaseMissing('auth_users', ['name' => 'Thandi Nkosi']);

        $this->patch(route('auth.users.toggle-status', $this->owner))->assertForbidden();
        $this->post(route('auth.users.let-in', $this->owner), ['how' => 'password'])->assertForbidden();
        $this->assertTrue(Hash::check('password', $this->owner->fresh()->password));

        $this->post(route('auth.users.store'), $this->newPerson('Cashier'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('auth_users', ['name' => 'Thandi Nkosi']);
    }

    public function test_the_last_owner_stays_and_nobody_switches_off_themselves(): void
    {
        $others = Role::where('name', 'Superuser')->first()->users()->where('auth_users.id', '!=', $this->owner->id)->get();
        $others->each->update(['status' => 'inactive']);
        $this->actingAs($this->owner)->patch(route('auth.users.toggle-status', $this->owner));
        $this->assertSame('active', $this->owner->fresh()->status);
        $this->patch(route('auth.users.update', $this->owner), $this->newPerson('Cashier', ['name' => 'Owner', 'username' => $this->owner->username]));
        $this->assertTrue($this->owner->fresh()->hasRole('Superuser'));
    }

    public function test_switched_off_and_signed_out_people_are_out_at_the_next_click(): void
    {
        $cashier = $this->person('Cashier');
        $this->actingAs($cashier)->withSession(['signed_in_at' => now()->subHour()->getTimestamp()])->get(route('sales.pos'))->assertOk();
        $cashier->forceFill(['signed_out_at' => now()])->save();
        $this->get(route('sales.pos'))->assertRedirect(route('login'));
        $this->assertGuest();

        $other = $this->person('Cashier');
        $other->update(['status' => 'inactive']);
        $this->actingAs($other)->get(route('sales.pos'))->assertRedirect(route('login'));
    }

    public function test_the_role_page_changes_only_what_was_ticked(): void
    {
        $role = Role::where('name', 'Cashier')->sole();
        $before = $role->systemRoutes()->pluck('name');
        $line = collect(app(PermissionList::class)->for($role, $this->owner))->flatMap(fn ($g) => $g['lines'])->firstWhere('label', 'See cost prices and profit');
        $this->assertSame('no', $line['has']);

        $this->actingAs($this->owner)->patch(route('auth.roles.update', $role), ['answers' => [$line['id'] => true]])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([...$before, 'see.cost'], $role->systemRoutes()->pluck('name')->all());
        $this->patch(route('auth.roles.update', $role), ['answers' => [$line['id'] => false]]);
        $this->assertEqualsCanonicalizing($before->all(), $role->systemRoutes()->pluck('name')->all());

        $this->patch(route('auth.roles.update', Role::where('name', 'Superuser')->value('id')), ['answers' => []])->assertForbidden();
        $this->get(route('auth.roles.show', $role))->assertOk();
    }

    public function test_a_new_role_starts_as_a_copy(): void
    {
        $from = Role::where('name', 'Cashier')->sole();
        $this->actingAs($this->owner)->post(route('auth.roles.store'), ['name' => 'Senior cashier', 'copy_from' => $from->id])->assertSessionHasNoErrors();
        $this->assertSame($from->systemRoutes()->count(), Role::where('name', 'Senior cashier')->sole()->systemRoutes()->count());
    }

    /** Whatever can be given must be visible in the yes/no list. */
    public function test_every_permission_is_covered_by_a_line(): void
    {
        $lines = collect(config('permissions.groups'))->flatten(1)->flatMap(fn ($l) => $l[1])->merge(config('permissions.owner_only'));
        $loose = SystemRoute::pluck('name')->reject(fn ($n) => EnforceRoutePermission::isExempt($n) || $lines->contains(fn ($p) => fnmatch($p, $n)))->values()->all();
        $this->assertSame([], $loose, 'Add these to a line in config/permissions.php.');
    }

    public function test_the_people_screens_open(): void
    {
        $person = $this->person('Cashier');
        $this->actingAs($this->owner);
        foreach ([route('auth.users.index'), route('auth.users.create'), route('auth.users.show', $person), route('auth.roles.index'), route('admin.employees.index'), route('admin.employees.create')] as $url) {
            $this->get($url)->assertOk();
        }
        $this->post(route('admin.employees.store'), ['employee_number' => 'E001', 'first_name' => 'Sipho', 'last_name' => 'Dube', 'branch_id' => $this->north->id, 'employment_type' => 'full_time'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('auth_users', ['name' => 'Sipho Dube']); // a staff record is not a login
    }

    public function test_an_update_adds_new_permissions_and_leaves_the_owners_choices_alone(): void
    {
        $cashier = Role::where('name', 'Cashier')->sole();
        $cashier->systemRoutes()->detach(SystemRoute::where('name', 'sales.invoices.index')->value('id')); // the owner's choice
        Role::whereIn('name', ['Branch manager', 'Mechanic'])->delete();
        SystemRoute::whereIn('name', ['see.cost', 'branch.all'])->delete();

        $this->assertSame(2, app(PermissionUpdater::class)->addNew());
        $this->assertTrue(Role::where('name', 'Manager')->sole()->hasRouteAccess('see.cost'));
        $this->assertFalse($cashier->fresh()->hasRouteAccess('sales.invoices.index'));
        $this->assertTrue(Role::where('name', 'Mechanic')->sole()->hasRouteAccess('workshop.board'));
        $this->assertSame(0, app(PermissionUpdater::class)->addNew());
    }
}
