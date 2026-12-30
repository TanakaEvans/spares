<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Part;
use App\Models\SalesDocument;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\Technician;
use App\Models\User;

/** What a new business does first, in order. Each step knows by itself when it is done. */
class SetupSteps
{
    public function __construct(private readonly SettingsService $settings, private readonly FeatureService $features) {}

    /** @return list<array{key:string,label:string,why:string,route:string,done:bool,later:bool}> */
    public function all(): array
    {
        $company = Company::first();
        $later = (array) $this->settings->get('setup.skipped');
        $steps = [
            ['business', 'Your business', 'Name, address, phone, VAT number and bank details, as they are printed on slips and invoices.', 'admin.company.index', filled($company?->name) && filled($company?->address) && filled($company?->phone)],
            ['what', 'What you do', 'Spares, workshop or both. Screens you do not need disappear.', 'admin.business-profile.index', Setting::where('key', 'business.type')->exists()],
            ['branches', 'Branches', 'Only one shop? Then press "Later" and go on.', 'admin.branches.index', Branch::where('status', 'active')->count() > 1],
            ['people', 'People', 'Give everybody their own login, so you can see who did what.', 'auth.users.index', User::active()->where('is_support', false)->count() > 1],
            ['goods', 'Parts, customers and suppliers', 'Load them from Excel, with what is on your shelves now.', 'imports.index', Part::exists() && (Supplier::exists() || Customer::where('is_walk_in', false)->exists())],
            ['printing', 'Slip and first sale', 'Choose how slips look, then make one small sale and print it.', 'admin.print-templates.index', SalesDocument::where('document_type', 'invoice')->exists()],
        ];

        if ($this->features->enabled('workshop')) {
            $mechanics = ['mechanics', 'Mechanics and labour prices', 'Who works on the cars, and what you charge for an hour.', 'workshop.technicians.index', Technician::exists()];
            array_splice($steps, 4, 0, [$mechanics]);
            if (! $this->features->enabled('sales.counter')) { // repairs only: no shelves to fill and no counter to try out
                $steps[5] = ['goods', 'Customers', 'Load them from Excel, or add each one when the car comes in. Parts can wait: you buy them for a job.', 'imports.index', Customer::where('is_walk_in', false)->exists()];
                $steps[6] = ['printing', 'First job', 'Book in a car, write down the work and make the invoice. Then you have seen everything once.', 'workshop.jobs.create', SalesDocument::where('document_type', 'invoice')->exists()];
            }
        }

        return array_map(fn ($s) => ['key' => $s[0], 'label' => $s[1], 'why' => $s[2], 'route' => $s[3], 'done' => $s[4], 'later' => ! $s[4] && in_array($s[0], $later, true)], $steps);
    }

    /** For the card on Overview; null when nothing is left to do. */
    public function progress(): ?array
    {
        $steps = collect($this->all());
        $left = $steps->where('done', false)->where('later', false);

        return $left->isEmpty() ? null : ['done' => $steps->count() - $left->count(), 'of' => $steps->count(), 'next' => $left->first()['label']];
    }

    public function later(string $key, bool $later): void
    {
        $now = collect((array) $this->settings->get('setup.skipped'))->reject(fn ($k) => $k === $key);
        $this->settings->set('setup.skipped', ($later ? $now->push($key) : $now)->values()->all());
    }
}
