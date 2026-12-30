<?php

namespace App\Http\Controllers\Workshop;

use App\Exceptions\ApprovalDeniedException;
use App\Exceptions\DomainException;
use App\Exceptions\ExpenseRefusedException;
use App\Exceptions\WorkshopException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Workshop\Concerns\StepsOnAJob;
use App\Models\Customer;
use App\Models\JobCard;
use App\Models\JobCardLabour;
use App\Services\OutsideWorkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Work on a job by another business, and who pays for the job. */
class OutsideWorkController extends Controller
{
    use StepsOnAJob;

    public function store(Request $request, JobCard $job, OutsideWorkService $outside): RedirectResponse
    {
        $data = $request->validate([
            'description' => ['required', 'string', 'max:255'], 'outside_by' => ['required', 'string', 'max:150'], 'cost' => ['nullable', 'numeric', 'min:0', 'max:9999999'], 'price' => ['required', 'numeric', 'min:0', 'max:9999999'], 'ask' => ['boolean'], 'supplier_id' => ['nullable', 'exists:suppliers,id'],
        ], ['description.required' => 'Say what they do.', 'outside_by.required' => 'Say who does it.', 'price.required' => 'What does the customer pay?']);

        return $this->tryTo($job, function () use ($job, $data, $outside) {
            if (in_array($job->status, ['booked', ...JobCard::OVER], true)) {
                throw new WorkshopException('Nothing can be added to this job now.', 'outside');
            }

            return $outside->add($job, $data)->estimate_id ? 'Added to the estimate. The customer must say yes first.' : 'Added to the job.';
        }, 'outside');
    }

    public function bill(Request $request, JobCardLabour $labour, OutsideWorkService $outside): RedirectResponse
    {
        $data = $request->validate([
            'total' => ['required', 'numeric', 'gt:0', 'max:9999999'], 'with_vat' => ['boolean'], 'paid_from' => ['required', 'in:till,bank,later'], 'reference' => ['nullable', 'string', 'max:100'],
            'slip' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'], 'approver_username' => ['nullable', 'string', 'max:150'], 'approver_password' => ['nullable', 'string', 'max:255'],
        ], ['total.required' => 'Enter the total of their bill.']);
        $this->sameBranch($labour->jobCard);
        try {
            $expense = $outside->bill($labour, $data, $request->user(), $request->file('slip'));
        } catch (WorkshopException|ExpenseRefusedException $e) {
            return back()->withErrors([$e->field => $e->userMessage()]);
        } catch (ApprovalDeniedException $e) {
            return back()->withErrors(['approver' => $e->userMessage()]);
        } catch (DomainException $e) {
            return back()->withErrors(['bill' => $e->userMessage()]);
        }

        return back()->with('success', "Their bill is saved as {$expense->expense_number}.");
    }

    /** A fleet or an insurance pays, not the person who brings the car. Empty: the customer pays. */
    public function payer(Request $request, JobCard $job): RedirectResponse
    {
        $data = $request->validate(['bill_to_customer_id' => ['nullable', 'exists:customers,id'], 'order_number' => ['nullable', 'string', 'max:60']]);

        return $this->tryTo($job, function () use ($job, $data) {
            if (in_array($job->status, JobCard::OVER, true)) {
                throw new WorkshopException('This job is finished.', 'payer');
            }
            $payer = isset($data['bill_to_customer_id']) && (int) $data['bill_to_customer_id'] !== $job->customer_id ? Customer::find($data['bill_to_customer_id']) : null;
            $job->update(['bill_to_customer_id' => $payer?->id, 'order_number' => trim((string) ($data['order_number'] ?? '')) ?: null]);

            return $payer ? "{$payer->name} pays for this job." : 'Saved.';
        }, 'payer');
    }
}
