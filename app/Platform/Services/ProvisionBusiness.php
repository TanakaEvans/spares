<?php

namespace App\Platform\Services;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Platform\Exceptions\AddressNotAvailableException;
use App\Platform\Models\Business;
use App\Platform\Models\BusinessDomain;
use App\Platform\Models\DatabaseServer;
use App\Services\CountryService;
use App\Services\LoginLinkService;
use App\Services\OpenInCountry;
use App\Services\Watch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Creates a complete shop without hands: register, database with its own user,
 * starting data, the owner's login. Any fault undoes everything, so nobody ever
 * sees half a shop (docs/product/10 §10.7).
 */
class ProvisionBusiness
{
    public function __construct(private readonly TemplateDatabase $template, private readonly SqlLoader $loader) {}

    /**
     * @param  array{name:string,slug:string,owner_name:string,owner_email:string,phone?:?string,city?:?string,country?:?string,status?:string,wave?:int,practice_of?:string}  $data
     * @return array{business:Business,link:string} the link lets the owner choose a password, once
     */
    public function create(array $data): array
    {
        $slug = $this->address($data['slug']);
        $file = $this->template->file();

        // Reserve the address first: the unique index decides between two people asking at once.
        $business = DB::connection('central')->transaction(function () use ($data, $slug) {
            $server = DatabaseServer::query()->where('accepts_new', true)->orderBy('id')->lockForUpdate()->get()
                ->first(fn ($s) => Business::where('database_server_id', $s->id)->count() < $s->max_businesses);
            if (! $server) {
                throw new \RuntimeException('No database server accepts new businesses.');
            }
            $id = Business::newId();
            $business = new Business([
                'id' => $id, 'name' => $data['name'], 'slug' => $slug, 'status' => 'creating', 'wave' => $data['wave'] ?? 3,
                'database_server_id' => $server->id, 'release' => config('tenancy.release'),
                'signing_key' => Str::random(64), 'contact_name' => $data['owner_name'],
                'contact_email' => $data['owner_email'], 'contact_phone' => $data['phone'] ?? null, 'practice_of' => $data['practice_of'] ?? null,
            ]);
            $business->setInternal('db_name', config('tenancy.database.prefix').$id);
            $business->setInternal('db_username', config('tenancy.database.prefix').$id);
            $business->setInternal('db_password', Str::random(32));
            if ($server->connection !== 'central') {
                $business->setInternal('db_connection', $server->connection);
            }
            $business->save();
            $business->domains()->create(['domain' => $slug.'.'.config('tenancy.base_domain'), 'is_primary' => true]);

            return $business;
        });

        try {
            $manager = $business->database()->manager();
            $manager->createDatabase($business);
            $link = $business->within(function () use ($business, $data, $file) {
                foreach (['app/private', 'app/public', 'app/backups', 'framework/cache/data'] as $dir) {
                    File::ensureDirectoryExists(storage_path($dir));
                }
                $this->loader->load(DB::connection(), $file);
                DB::purge('tenant');

                return $this->fillIn($business, $data);
            });
            $business->update(['status' => $data['status'] ?? 'active']);
        } catch (Throwable $e) {
            $this->undo($business);
            Log::critical('platform.provision_failed', ['slug' => $slug, 'error' => $e->getMessage()]);
            $this->alert("A new shop could not be created ({$slug})", $e->getMessage());
            throw $e;
        }

        Log::info('platform.business_created', ['business' => $business->id]);

        return ['business' => $business, 'link' => $business->url('/welcome/'.$link)];
    }

    /** @param array<string, mixed> $data */
    private function fillIn(Business $business, array $data): string
    {
        return DB::transaction(function () use ($data) {
            Company::firstOrFail()->update(array_filter([
                'name' => $data['name'], 'trading_name' => $data['name'], 'email' => $data['owner_email'],
                'phone' => $data['phone'] ?? null, 'city' => $data['city'] ?? null,
            ]));
            Branch::where('is_main_branch', true)->firstOrFail()->update(array_filter([
                'email' => $data['owner_email'], 'phone' => $data['phone'] ?? null, 'city' => $data['city'] ?? null,
            ]));
            app(OpenInCountry::class)->open($data['country'] ?? app(CountryService::class)->find((string) config('setup.company.country')) ?? 'ZW');

            $owner = User::create([
                'name' => $data['owner_name'], 'email' => $data['owner_email'],
                'username' => Str::lower($data['owner_email']), 'status' => 'active',
                'password' => Hash::make(Str::random(40)), // nobody knows it; the link replaces it
            ]);
            $owner->roles()->attach(Role::where('name', 'Superuser')->firstOrFail()->id);

            return app(LoginLinkService::class)->create($owner, now()->addDays(7));
        });
    }

    /** The web address, checked. @throws AddressNotAvailableException */
    public function address(string $wanted): string
    {
        $slug = Str::slug($wanted);
        if (strlen($slug) < 3 || strlen($slug) > 40) {
            throw new AddressNotAvailableException($wanted, 'Use 3 to 40 letters or numbers.');
        }
        if (ctype_digit($slug[0]) && ctype_digit(str_replace('-', '', $slug))) {
            throw new AddressNotAvailableException($wanted, 'Use at least one letter.');
        }
        if (in_array($slug, config('tenancy.reserved_addresses'), true)
            || Business::where('slug', $slug)->exists()
            || BusinessDomain::where('domain', $slug.'.'.config('tenancy.base_domain'))->exists()) {
            throw new AddressNotAvailableException($wanted, 'That address is taken. Try another one.');
        }

        return $slug;
    }

    /** Remove a business that was never finished. Refuses anything that ever went live. */
    private function undo(Business $business): void
    {
        if ($business->fresh()?->status !== 'creating') {
            return;
        }
        $this->erase($business);
    }

    /** Database, database user, files and register entry. The caller must have checked that this is wanted. */
    public function erase(Business $business): void
    {
        foreach (Business::where('practice_of', $business->id)->get() as $practice) {
            $this->erase($practice);
        }
        tenancy()->end();
        DB::purge('tenant');
        $config = $business->database();
        if (! str_starts_with((string) $config->getName(), (string) config('tenancy.database.prefix'))) {
            throw new \RuntimeException('Refusing to delete a database that the platform did not create.');
        }
        foreach ([fn () => $config->manager()->deleteDatabase($business),
            fn () => method_exists($config->manager(), 'deleteUser') ? $config->manager()->deleteUser($config) : null] as $step) {
            try {
                $step();
            } catch (Throwable $e) {
                Log::warning('platform.erase_step_failed', ['business' => $business->id, 'error' => $e->getMessage()]);
            }
        }
        if (preg_match('/^b[a-z0-9]{9}$/', $business->id)) {
            File::deleteDirectory(config('tenancy.central_storage').'/businesses/'.$business->id);
        }
        $business->delete();
    }

    public function alert(string $subject, string $message): void
    {
        Watch::tell("{$subject}. {$message}");
        if (! $to = config('tenancy.alert_email')) {
            return;
        }
        try {
            Mail::raw($message, fn ($m) => $m->to($to)->subject('[SparesPro platform] '.$subject));
        } catch (Throwable $e) {
            Log::error('platform.alert_failed', ['error' => $e->getMessage()]);
        }
    }
}
