<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Supplier;
use App\Services\BranchContext;
use App\Services\HeadOffice;
use App\Services\PlaceOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Buy for all branches at once (docs/modules/01-inventory-management/1.13-head-office.md). */
class GroupOrderController extends Controller
{
    public function index(HeadOffice $office, BranchContext $context): Response
    {
        return Inertia::render('Purchasing/GroupOrders', [
            'rows' => $office->toBuy($this->mine($context)),
            'suppliers' => Supplier::active()->whereNull('sister_company_id')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, HeadOffice $office, BranchContext $context): RedirectResponse
    {
        $data = $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:5000'], 'rows.*.branch_id' => ['required', Rule::in($this->mine($context))], 'rows.*.part_id' => ['required', 'exists:parts,id'],
            'rows.*.qty' => ['required', 'numeric', 'gt:0', 'max:9999999'], 'rows.*.supplier_id' => ['required', 'exists:suppliers,id'], 'rows.*.cost' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ], ['rows.required' => 'Tick at least one part.', 'rows.*.supplier_id.required' => 'Choose a supplier for every part you tick.']);
        try {
            $made = $office->order($data['rows'], $request->user()->id);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['rows' => $e->getMessage()]);
        }

        $to = $made->count() === 1 ? redirect()->route('purchasing.orders.show', $made->first()) : redirect()->route('purchasing.orders.index');

        return $to->with(...PlaceOrder::say($made));
    }

    /** @return list<int> */
    private function mine(BranchContext $context): array
    {
        return $context->reachable() ?? Branch::where('status', 'active')->pluck('id')->all();
    }
}
