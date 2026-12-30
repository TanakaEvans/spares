<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Company;
use App\Models\GlYear;
use App\Models\NumberSequence;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Adding a company: its own years, numbers and first branch, all at once. */
class CompanyService
{
    /** One list for all companies: they share these. */
    private const SHARED_NUMBERS = ['customer', 'supplier', 'kit', 'job_part'];

    public function __construct(private readonly SisterCompanies $sisters) {}

    /** @param  array<string,mixed>  $data  fields of the company, with `short_code` and `year_starts` (month 1 to 12) */
    public function add(array $data): Company
    {
        return DB::transaction(function () use ($data) {
            $first = app(Companies::class)->first();
            $company = Company::create(['short_code' => mb_strtoupper($data['short_code']), 'country' => $first->country, 'currency' => $first->currency, 'status' => 'active'] + collect($data)->except('year_starts')->all());

            $start = Carbon::create(today()->year, (int) $data['year_starts'], 1)->startOfDay();
            $start = $start->isFuture() ? $start->subYear() : $start;
            app(FinancialYearService::class)->open($start, $company->id);

            foreach (NumberSequence::whereNull('branch_id')->whereNull('company_id')->whereNotIn('type', self::SHARED_NUMBERS)->get() as $number) {
                NumberSequence::create(['company_id' => $company->id, 'prefix' => "{$company->short_code}-{$number->prefix}", 'next_number' => 1] + $number->only('type', 'include_date', 'date_format', 'padding', 'reset_frequency'));
            }
            app(BranchContext::class)->forget();

            return $company;
        });
    }

    public function change(Company $company, array $data): void
    {
        $company->update($data);
        $this->sisters->rename($company);
    }

    /** A short code from the name: "North Auto Parts" → NAP. */
    public function code(string $name): string
    {
        $words = array_values(array_filter(explode(' ', Str::upper(preg_replace('/[^A-Za-z0-9 ]/', '', Str::ascii($name))))));
        $code = count($words) > 1 ? implode('', array_map(fn ($w) => $w[0], array_slice($words, 0, 4))) : substr($words[0] ?? 'CO', 0, 3);
        for ($try = $code, $n = 2; Company::where('short_code', $try)->exists(); $n++) {
            $try = substr($code, 0, 4).$n;
        }

        return $try;
    }

    /** Years of a company that ended and were never opened again are kept: papers point to them. */
    public function hasWork(Company $company): bool
    {
        return Branch::where('company_id', $company->id)->exists() || GlYear::where('company_id', $company->id)->whereHas('periods', fn ($q) => $q->whereIn('id', DB::table('gl_journals')->select('period_id')))->exists();
    }
}
