<?php

namespace App\Services;

use App\Exceptions\RequisitionException;
use App\Models\ApprovalRequest;
use App\Models\GoodsReceivedNote;
use App\Models\Part;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequisition;
use App\Models\PurchaseRequisitionLine;
use App\Models\User;
use App\Notifications\SystemAlert;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Staff ask for parts to be bought (docs/product/18-purchase-requisitions.md). A yes puts the lines on
 * *What to order*; ReorderService makes the orders. Nothing here touches stock or the books.
 */
class RequisitionService
{
    public const RULE = 'requisition';

    public function __construct(private readonly NumberSequenceService $sequences, private readonly BusinessRules $rules, private readonly PricingService $pricing) {}

    /**
     * Save a new one, or change one that was not sent or not approved.
     *
     * @param  array{branch_id:int, needed_by?:?string, urgent?:bool, purpose?:?string, lines:list<array{part_id:int, qty:float}>}  $data
     */
    public function save(array $data, User $by, ?PurchaseRequisition $requisition = null): PurchaseRequisition
    {
        return DB::transaction(function () use ($data, $by, $requisition) {
            $head = ['branch_id' => (int) $data['branch_id'], 'needed_by' => $data['needed_by'] ?? null, 'urgent' => (bool) ($data['urgent'] ?? false), 'purpose' => $data['purpose'] ?? null];
            if ($requisition) {
                $requisition = $this->locked($requisition);
                if (! $requisition->isEditable()) {
                    throw new RequisitionException("{$requisition->number} was sent, so it cannot be changed. Take it back first.");
                }
                $requisition->update([...$head, 'status' => 'draft', 'estimated_total' => null, 'decided_by' => null, 'decided_at' => null, 'answer' => null]);
                $requisition->lines()->delete();
            } else {
                $requisition = PurchaseRequisition::create([...$head, 'number' => $this->sequences->next('purchase_requisition', $head['branch_id']), 'requested_by' => $by->id, 'status' => 'draft']);
            }
            foreach (collect($data['lines'])->groupBy('part_id') as $part => $same) { // a part stands on it once
                $requisition->lines()->create(['part_id' => (int) $part, 'qty' => round((float) $same->sum('qty'), 2)]);
            }

            return $requisition->fresh('lines');
        });
    }

    /** Ask for a yes, or approve it at once when this person may. */
    public function send(PurchaseRequisition $requisition, User $by): PurchaseRequisition
    {
        return DB::transaction(function () use ($requisition, $by) {
            $requisition = $this->locked($requisition);
            if (! $requisition->isEditable()) {
                throw new RequisitionException("{$requisition->number} was sent already.");
            }
            $lines = $requisition->lines()->with('part')->get();
            if ($lines->isEmpty()) {
                throw new RequisitionException('Add at least one part.');
            }
            if ($old = $lines->first(fn ($l) => ! $l->part->is_active)) {
                throw new RequisitionException("{$old->part->part_number} is not in use any more. Take it off the list.");
            }
            foreach ($lines as $line) {
                $cost = $this->pricing->costFor($line->part_id, $requisition->branch_id) ?: $this->pricing->costFor($line->part_id);
                $line->update(['estimated_cost' => $cost > 0 ? $cost : null]);
            }
            $total = round($lines->sum(fn ($l) => (float) $l->qty * (float) $l->estimated_cost), 2);
            $unknown = $lines->whereNull('estimated_cost')->count();
            $requisition->update(['status' => 'waiting', 'sent_at' => now(), 'estimated_total' => $total, 'decided_by' => null, 'decided_at' => null, 'answer' => null]);

            // A part nobody has a cost for could be anything: it always waits.
            $asks = $this->rules->over(self::RULE, $total, $requisition->branch_id) || ($unknown > 0 && $this->rules->isOn(self::RULE, $requisition->branch_id));
            if (! $asks || $this->rules->passes($by, self::RULE, $total, $requisition->branch_id)) {
                $this->approve($requisition, $asks ? $by : null);

                return $requisition;
            }
            $notes = implode('. ', array_filter([
                $lines->take(6)->map(fn ($l) => (float) $l->qty.' × '.$l->part->part_number)->join(', ').($lines->count() > 6 ? ' and '.($lines->count() - 6).' more' : ''),
                $requisition->purpose, $requisition->needed_by ? 'Needed by '.$requisition->needed_by->format('j M Y') : null,
                $unknown ? "The cost of {$unknown} ".($unknown === 1 ? 'part is' : 'parts is').' not known, so it is not in the amount' : null,
            ]));
            app(ApprovalService::class)->ask(self::RULE, $requisition->branch_id, ($requisition->urgent ? 'Urgent: ' : '')."Requisition {$requisition->number}", $total, $by, $requisition, ['notes' => $notes]);

            return $requisition;
        });
    }

    /** The last yes was given. `$by` null: no rule asked for one. */
    public function approve(PurchaseRequisition $requisition, ?User $by): void
    {
        $requisition = $this->locked($requisition);
        if ($requisition->status === 'waiting') {
            $requisition->update(['status' => 'approved', 'decided_by' => $by?->id, 'decided_at' => now()]);
        }
    }

    public function decline(PurchaseRequisition $requisition, User $by, ?string $why): void
    {
        $requisition = $this->locked($requisition);
        if ($requisition->status === 'waiting') {
            $requisition->update(['status' => 'declined', 'decided_by' => $by->id, 'decided_at' => now(), 'answer' => $why]);
        }
    }

    /** Back to a draft, so it can be changed. */
    public function takeBack(PurchaseRequisition $requisition, User $by): void
    {
        DB::transaction(function () use ($requisition, $by) {
            $questions = $this->questions($requisition);
            $requisition = $this->locked($requisition);
            if ($requisition->status !== 'waiting') {
                throw new RequisitionException('Somebody already answered. Open it again to see the answer.');
            }
            $this->stopAsking($questions, $by);
            $requisition->update(['status' => 'draft']);
        });
    }

    /** Not wanted any more. What is on an order still comes; the rest is not ordered. */
    public function cancel(PurchaseRequisition $requisition, User $by): PurchaseRequisition
    {
        return DB::transaction(function () use ($requisition, $by) {
            $questions = $this->questions($requisition);
            $requisition = $this->locked($requisition);
            if (in_array($requisition->status, ['cancelled', 'closed'], true)) {
                return $requisition;
            }
            $lines = $requisition->lines()->progress()->get();
            if ($requisition->status === 'approved' && $lines->every(fn ($l) => $l->toOrder() <= 0)) {
                throw new RequisitionException('Everything on it is ordered. Cancel the order to the supplier instead.');
            }
            $this->stopAsking($questions, $by);
            $requisition->update(['status' => $lines->contains(fn ($l) => $l->ordered_qty > 0) ? 'closed' : 'cancelled']);

            return $requisition;
        });
    }

    /** Approved lines with something left to order. @return Collection<int, PurchaseRequisitionLine> */
    public function toOrder(int|array|null $branch = null): Collection
    {
        return PurchaseRequisitionLine::progress()->open()->whereHas('requisition', fn ($q) => $q->where('status', 'approved')->when($branch, fn ($x) => $x->whereIn('branch_id', (array) $branch)))
            ->with('requisition.requestedBy:id,name', 'requisition.branch:id,name', 'part:id,part_number,description,is_active')->get()
            ->sortBy([fn ($a, $b) => $b->requisition->urgent <=> $a->requisition->urgent, fn ($a, $b) => ($a->requisition->needed_by?->toDateString() ?? '9999') <=> ($b->requisition->needed_by?->toDateString() ?? '9999'), ['id', 'asc']])->values();
    }

    /** Pieces asked for by staff that are not ordered yet. @return array<string, float> "branch|part" => pieces */
    public function asked(int|array|null $branch = null, array $statuses = ['approved'], ?int $except = null): array
    {
        return PurchaseRequisitionLine::progress()->open()->with('requisition:id,branch_id')
            ->whereHas('requisition', fn ($q) => $q->whereIn('status', $statuses)->when($branch, fn ($x) => $x->whereIn('branch_id', (array) $branch))->when($except, fn ($x) => $x->whereKeyNot($except)))->get()
            ->groupBy(fn ($l) => $l->requisition->branch_id.'|'.$l->part_id)->map(fn ($same) => round($same->sum(fn ($l) => $l->toOrder()), 2))->all();
    }

    /** @return list<int> the requisitions behind rows to order */
    public function idsBehind(array $rows): array
    {
        $lines = array_filter(array_column($rows, 'requisition_line_id'));

        return $lines ? PurchaseRequisitionLine::whereIn('id', $lines)->distinct()->pluck('requisition_id')->all() : [];
    }

    /**
     * May these lines be ordered? Inside the transaction that makes the orders; two buyers cannot order the same line twice.
     *
     * @param  Collection<int, array>  $rows  rows of ReorderService::createOrders()
     * @param  list<int>  $ids  idsBehind(): looked up before the transaction. The lock must be its first read, or MySQL shows the orders as they were before the wait.
     */
    public function assertMayOrder(Collection $rows, int $branchId, array $ids): void
    {
        $asked = $rows->filter(fn ($r) => ! empty($r['requisition_line_id']))->groupBy('requisition_line_id');
        if ($asked->isEmpty()) {
            return;
        }
        $heads = PurchaseRequisition::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $lines = PurchaseRequisitionLine::progress()->whereIn('purchase_requisition_lines.id', $asked->keys())->with('part:id,part_number,is_active')->get()->keyBy('id');
        foreach ($asked as $id => $same) {
            $line = $lines->get($id);
            $head = $line ? $heads->get($line->requisition_id) : null;
            if (! $head || $head->status !== 'approved' || $head->branch_id !== $branchId || $same->contains(fn ($r) => (int) $r['part_id'] !== $line->part_id)) {
                throw new RequisitionException('One of the requisitions is not approved for this branch. Open What to order again.', ['line' => $id]);
            }
            if (! $line->part->is_active) {
                throw new RequisitionException("{$line->part->part_number} is not in use any more. Untick it.");
            }
            if ($line->toOrder() <= 0) {
                throw new RequisitionException("{$line->part->part_number} of {$head->number} is ordered already. Open What to order again.");
            }
            if ((float) $same->sum('qty') > $line->toOrder() + 0.004) {
                throw new RequisitionException("{$head->number} asks for {$line->toOrder()} more of {$line->part->part_number}. Order no more than that.");
            }
        }
    }

    /** What to know about a part before asking for it. @return array{on_hand:float, coming:float, asked:float} */
    public function known(int $part, int $branch, array $coming, array $asked): array
    {
        return ['on_hand' => (float) DB::table('stock_levels')->where('part_id', $part)->where('branch_id', $branch)->value('qty_on_hand'), 'coming' => $coming["{$branch}|{$part}"] ?? 0.0, 'asked' => $asked["{$branch}|{$part}"] ?? 0.0];
    }

    /** Parts for the search box of a requisition; a replaced part comes with its new number. */
    public function find(string $words, int $branch): array
    {
        $coming = app(BranchNeeds::class)->coming($branch);
        $asked = $this->asked($branch, ['approved', 'waiting']);

        return Part::search($words)->active()->limit(8)->get()->map(function (Part $p) use ($branch, $coming, $asked) {
            $now = $p->resolveCurrent();
            $now = $now->is_active ? $now : $p;

            return ['id' => $now->id, 'part_number' => $now->part_number, 'description' => $now->description, 'instead_of' => $now->is($p) ? null : $p->part_number] + $this->known($now->id, $branch, $coming, $asked);
        })->unique('id')->values()->all();
    }

    /** The order was placed: tell who asked. */
    public function ordered(PurchaseOrder $order): void
    {
        $this->tell($this->behind($order->lines()->pluck('requisition_line_id')), $order->buyer_id, 'requisition.ordered', 'Your parts are ordered', fn ($r) => "{$r->number}: order {$order->po_number}".($order->expected_date ? ', expected '.$order->expected_date->format('j M') : ''));
    }

    /** Goods came in: tell who asked. */
    public function arrived(GoodsReceivedNote $grn): void
    {
        $lines = $grn->lines()->with('poLine:id,requisition_line_id')->get()->filter(fn ($l) => $l->accepted() > 0)->map(fn ($l) => $l->poLine?->requisition_line_id);
        $this->tell($this->behind($lines), $grn->received_by, 'requisition.arrived', 'Your parts are here', fn ($r) => "{$r->number}: came in with {$grn->grn_number}");
    }

    /** @return Collection<int, PurchaseRequisition> */
    private function behind(Collection $lineIds): Collection
    {
        $ids = $lineIds->filter()->unique();

        return $ids->isEmpty() ? collect() : PurchaseRequisition::whereHas('lines', fn ($q) => $q->whereIn('id', $ids))->with('requestedBy')->get();
    }

    private function tell(Collection $requisitions, ?int $doneBy, string $event, string $title, \Closure $words): void
    {
        foreach ($requisitions as $r) {
            if ($r->requested_by !== $doneBy) {
                $r->requestedBy?->notify(new SystemAlert($event, ['label' => 'Requisition'], ['title' => $title, 'message' => $words($r), 'url' => route('purchasing.requisitions.show', $r)]));
            }
        }
    }

    /** Locked before the requisition itself, in the same order as somebody who answers. */
    private function questions(PurchaseRequisition $requisition): Collection
    {
        return ApprovalRequest::whereMorphedTo('subject', $requisition)->where('status', 'waiting')->lockForUpdate()->get();
    }

    private function stopAsking(Collection $questions, User $by): void
    {
        $questions->each(fn (ApprovalRequest $a) => $a->update(['status' => 'withdrawn', 'decided_by' => $by->id, 'decided_at' => now()]));
    }

    private function locked(PurchaseRequisition $requisition): PurchaseRequisition
    {
        return PurchaseRequisition::lockForUpdate()->findOrFail($requisition->id);
    }
}
