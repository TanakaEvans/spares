<?php

namespace App\Http\Controllers\Workshop;

use App\Http\Controllers\Concerns\ListQuery;
use App\Http\Controllers\Controller;
use App\Models\ApprovedSupplier;
use App\Models\GrnLine;
use App\Models\JobCard;
use App\Models\JobCardPart;
use App\Models\Supplier;
use App\Models\WarrantyClaim;
use App\Services\NumberSequenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WarrantyClaimController extends Controller
{
    use ListQuery;

    public function index(Request $request): Response
    {
        return Inertia::render('Workshop/Warranty/Index', [
            'claims' => $this->listApply(
                WarrantyClaim::seen()->with('supplier:id,name', 'jobCard:id,job_number', 'part:id,part_number')
                    ->when($request->string('status')->toString(), fn ($q, $s) => $q->where('status', $s)),
                $request,
                [
                    'searchable' => ['claim_number', 'fault', 'supplier.name', 'jobCard.job_number', 'part.part_number'],
                    'sortable' => [
                        'claim_number' => 'claim_number', 'status' => 'status',
                        'claim_amount' => 'claim_amount', 'credit_amount' => 'credit_amount',
                        'created_at' => 'created_at',
                    ],
                    'dateColumn' => 'created_at',
                    'defaultSort' => ['id' => 'desc'],
                ]
            )->pages(20)->withQueryString()
                ->through(fn (WarrantyClaim $c) => [
                    'id' => $c->id, 'claim_number' => $c->claim_number,
                    'supplier' => $c->supplier?->name, 'supplier_id' => $c->supplier_id,
                    'job_number' => $c->jobCard?->job_number, 'job_card_id' => $c->job_card_id,
                    'part_number' => $c->part?->part_number, 'part_id' => $c->part_id, 'status' => $c->status,
                    'claim_amount' => (float) $c->claim_amount, 'credit_amount' => (float) $c->credit_amount, 'fault' => $c->fault,
                ]),
            'suppliers' => Supplier::active()->orderBy('name')->get(['id', 'name']),
            // A claim can start from the part itself, on the job card or on the car's page.
            'start' => $this->fitted($request->integer('fitted')),
            'filters' => $this->listFilters($request, ['status']) + ['find' => mb_substr($request->string('find')->toString(), 0, 60)],
        ]);
    }

    public function show(WarrantyClaim $claim): Response
    {
        $claim->load('supplier:id,name', 'part:id,part_number,description', 'jobCard:id,job_number,status,customer_id,vehicle_id,sales_document_id',
            'jobCard.customer:id,name', 'jobCard.vehicle:id,registration', 'jobCard.invoice:id,document_number');

        return Inertia::render('Workshop/Warranty/Show', [
            'claim' => [
                'id' => $claim->id,
                'claim_number' => $claim->claim_number,
                'status' => $claim->status,
                'fault' => $claim->fault,
                'claim_amount' => (float) $claim->claim_amount,
                'credit_amount' => (float) $claim->credit_amount,
                'supplier_ref' => $claim->supplier_ref,
                'created_at' => $claim->created_at?->toDateString(),
                'updated_at' => $claim->updated_at?->toDateTimeString(),
                'supplier' => $claim->supplier?->name,
                'supplier_id' => $claim->supplier_id,
                'part_number' => $claim->part?->part_number,
                'part_description' => $claim->part?->description,
                'part_id' => $claim->part_id,
                'job_number' => $claim->jobCard?->job_number,
                'job_card_id' => $claim->job_card_id,
                'job_status' => $claim->jobCard?->status,
                'customer' => $claim->jobCard?->customer?->name,
                'customer_id' => $claim->jobCard?->customer_id,
                'vehicle' => $claim->jobCard?->vehicle?->registration,
                'vehicle_id' => $claim->jobCard?->vehicle_id,
                'invoice_number' => $claim->jobCard?->invoice?->document_number,
                'invoice_id' => $claim->jobCard?->sales_document_id,
            ],
        ]);
    }

    public function store(Request $request, NumberSequenceService $seq): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['nullable', 'exists:suppliers,id'], 'job_card_part_id' => ['nullable', 'exists:job_card_parts,id'], 'part_id' => ['nullable', 'exists:parts,id'],
            'fault' => ['required', 'string', 'max:1000'], 'claim_amount' => ['required', 'numeric', 'min:0'],
        ]);
        if ($line = JobCardPart::find($data['job_card_part_id'] ?? 0)) {
            abort_unless(JobCard::reachable()->whereKey($line->job_card_id)->exists(), 404);
            $data = ['part_id' => $line->part_id, 'job_card_id' => $line->job_card_id] + $data;
        }
        WarrantyClaim::create($data + ['claim_number' => $seq->next('warranty_claim'), 'status' => 'draft']);

        return back()->with('success', 'Warranty claim raised.');
    }

    /** Parts we fitted, by part number, job or number plate: the one that failed is chosen from these. */
    public function lookup(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $found = mb_strlen($q) < 2 ? collect() : JobCardPart::where('status', 'issued')->whereHas('jobCard', fn ($j) => $j->reachable())
            ->where(fn ($x) => $x->where('description', 'like', "%{$q}%")->orWhereHas('part', fn ($p) => $p->where('part_number', 'like', "%{$q}%"))
                ->orWhereHas('jobCard', fn ($j) => $j->where('job_number', 'like', "%{$q}%")->orWhereHas('vehicle', fn ($v) => $v->where('registration', 'like', "%{$q}%"))))
            ->latest('issued_at')->limit(10)->pluck('id');

        return response()->json(['fitted' => $found->map(fn (int $id) => $this->fitted($id))->values()]);
    }

    /** One fitted part with what a claim needs: when, on which car, who sold it to us and for how much. */
    private function fitted(int $id): ?array
    {
        $line = $id ? JobCardPart::where('status', 'issued')->whereHas('jobCard', fn ($j) => $j->reachable())->with('part:id,part_number', 'jobCard.vehicle:id,registration')->find($id) : null;
        if (! $line) {
            return null;
        }
        $supplier = GrnLine::where('part_id', $line->part_id)->where('created_at', '<=', $line->issued_at)->latest('id')->with('grn:id,supplier_id')->first()?->grn?->supplier_id
            ?? ApprovedSupplier::where('part_id', $line->part_id)->orderByDesc('is_preferred')->value('supplier_id');

        return ['id' => $line->id, 'part_number' => $line->part?->part_number, 'description' => $line->description, 'job_number' => $line->jobCard->job_number, 'car' => $line->jobCard->vehicle?->registration,
            'fitted_on' => $line->issued_at?->toDateString(), 'months' => $line->issued_at ? (int) $line->issued_at->diffInMonths(now()) : null, 'supplier_id' => $supplier,
            'cost' => round((float) $line->qty * (float) $line->unit_cost, 2)];
    }

    public function transition(Request $request, WarrantyClaim $warrantyClaim): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:submitted,acknowledged,approved,rejected,credited'],
            'credit_amount' => ['nullable', 'numeric', 'min:0'],
            'supplier_ref' => ['nullable', 'string', 'max:60'],
        ]);
        $warrantyClaim->update([
            'status' => $data['status'],
            'credit_amount' => $data['status'] === 'credited' ? ($data['credit_amount'] ?? $warrantyClaim->claim_amount) : $warrantyClaim->credit_amount,
            'supplier_ref' => $data['supplier_ref'] ?? $warrantyClaim->supplier_ref,
        ]);

        return back()->with('success', "Claim {$warrantyClaim->claim_number} marked {$warrantyClaim->status}.");
    }
}
