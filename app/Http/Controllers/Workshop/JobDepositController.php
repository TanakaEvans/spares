<?php

namespace App\Http\Controllers\Workshop;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workshop\Concerns\StepsOnAJob;
use App\Models\JobCard;
use App\Models\JobCardDeposit;
use App\Services\CurrencyService;
use App\Services\JobDepositService;
use App\Services\PayWayService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Money the customer pays before the job is invoiced. */
class JobDepositController extends Controller
{
    use StepsOnAJob;

    public function __construct(private readonly JobDepositService $deposits) {}

    public function store(Request $request, JobCard $job, CurrencyService $currency): RedirectResponse
    {
        $data = $request->validate(['payments' => ['required', 'array', 'min:1'], ...PayWayService::rules()]);

        return $this->tryTo($job, function () use ($job, $data, $request, $currency) {
            $taken = $this->deposits->take($job, $data['payments'], $request->user()->id);

            return $currency->say($taken).' is held for this job. It comes off the invoice.';
        }, 'deposit');
    }

    public function giveBack(Request $request, JobCardDeposit $deposit): RedirectResponse
    {
        return $this->tryTo($deposit->jobCard, function () use ($deposit, $request) {
            $this->deposits->giveBack($deposit, $request->user()->id);

            return 'The deposit is given back.';
        }, 'deposit');
    }
}
