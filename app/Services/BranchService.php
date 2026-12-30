<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Company;
use App\Models\GoodsReceivedNote;
use App\Models\JobCard;
use App\Models\Layby;
use App\Models\PurchaseOrder;
use App\Models\SalesDocument;
use App\Models\Setting;
use App\Models\StockLevel;
use App\Models\StockTake;
use App\Models\StockTransfer;
use App\Models\SupplierInvoice;
use App\Models\User;
use App\Platform\Exceptions\RefusedException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Opening and closing a branch (docs/product/12 §12.5). */
class BranchService
{
    public function __construct(private readonly SettingsService $settings, private readonly AuditLogService $audit) {}

    /** @param array{name:string,code:?string,address:?string,city:?string,phone:?string,email:?string,does:string,company_id?:?int,copy_from:?int,people:list<int>} $data */
    public function open(array $data, User $by): Branch
    {
        return DB::transaction(function () use ($data, $by) {
            $branch = Branch::create(['company_id' => ($data['company_id'] ?? null) ?: app(Companies::class)->first()?->id, 'name' => $data['name'], 'code' => ($data['code'] ?? null) ?: $this->code($data['name']), 'address' => $data['address'] ?? null,
                'city' => $data['city'] ?? null, 'phone' => $data['phone'] ?? null, 'email' => $data['email'] ?? null, 'status' => 'active', 'is_main_branch' => ! Branch::exists()]);

            if ($from = $data['copy_from'] ?? null) {
                foreach (Setting::where('branch_id', $from)->get() as $row) {
                    $this->settings->set($row->key, $this->settings->get($row->key, $from), $branch, $by->id);
                }
            }
            $workshop = in_array($data['does'], ['workshop', 'both'], true);
            if ($data['does'] === 'store') {
                $this->settings->set('feature.sales.counter', false, $branch, $by->id);
            }
            if (app(FeatureService::class)->enabled('workshop', $branch) !== $workshop) {
                $this->settings->set('feature.workshop', $workshop, $branch, $by->id);
            }
            foreach (User::whereIn('id', $data['people'] ?? [])->get() as $person) {
                $person->branches()->syncWithoutDetaching([$branch->id => ['is_home' => $person->branches()->doesntExist()]]);
                $this->audit->record('user.branches_changed', $person, null, ['added' => $branch->name], userId: $by->id);
            }
            app(BranchContext::class)->forget();

            return $branch;
        });
    }

    /**
     * What must be finished before this branch can close, each with where to do it.
     *
     * @return list<array{what:string,count:int|string,url:string}>
     */
    public function unfinished(Branch $branch): array
    {
        $at = fn (string $route, array $more = []) => route($route, ['branch_id' => $branch->id] + $more);
        $grns = GoodsReceivedNote::where('branch_id', $branch->id)->where('status', 'posted')->whereNotIn('id', SupplierInvoice::whereIn('status', ['matched', 'posted'])->whereNotNull('grn_id')->select('grn_id'));
        $list = [
            ['parts still in stock', StockLevel::where('branch_id', $branch->id)->where('qty_on_hand', '!=', 0)->count(), $at('inventory.stock.index')],
            ['jobs not finished', JobCard::where('branch_id', $branch->id)->whereNotIn('status', JobCard::OVER)->count(), $at('workshop.jobs.index')],
            ['stock moves on the way', StockTransfer::whereIn('status', ['draft', 'dispatched'])->where(fn ($q) => $q->where('from_branch_id', $branch->id)->orWhere('to_branch_id', $branch->id))->count(), $at('inventory.transfers.index')],
            ['lay-bys not paid up', Layby::where('branch_id', $branch->id)->where('status', 'active')->count(), $at('sales.laybys.index')],
            ['orders to suppliers still open', PurchaseOrder::where('branch_id', $branch->id)->whereIn('status', ['draft', 'submitted', 'confirmed', 'partial'])->count(), $at('purchasing.orders.index')],
            ['deliveries without a supplier invoice', $grns->count(), $at('purchasing.invoices.index')],
            ['customer orders not invoiced', SalesDocument::where('branch_id', $branch->id)->where('document_type', 'order')->where('status', 'confirmed')->count(), $at('sales.orders.index')],
            ['stock counts not finished', StockTake::where('branch_id', $branch->id)->whereNotIn('status', ['posted', 'cancelled'])->count(), $at('inventory.stock-takes.index')],
        ];

        return collect($list)->filter(fn ($l) => $l[1] > 0)->map(fn ($l) => ['what' => $l[0], 'count' => $l[1], 'url' => $l[2]])->values()->all();
    }

    public function close(Branch $branch): void
    {
        if ($branch->is_main_branch) {
            throw new RefusedException('This is the main branch. Make another branch the main one first.');
        }
        if ($this->unfinished($branch) !== []) {
            throw new RefusedException("{$branch->name} cannot close yet. Finish the list on this page first.");
        }
        $branch->update(['status' => 'inactive']);
        app(BranchContext::class)->forget();
    }

    public function reopen(Branch $branch): void
    {
        $branch->update(['status' => 'active']); // the plan is checked when it is saved
        app(BranchContext::class)->forget();
    }

    public function makeMain(Branch $branch): void
    {
        DB::transaction(function () use ($branch) {
            Branch::where('id', '!=', $branch->id)->update(['is_main_branch' => false]);
            $branch->update(['is_main_branch' => true]);
        });
        app(BranchContext::class)->forget();
    }

    private function code(string $name): string
    {
        $base = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', Str::ascii($name)) ?: 'BRA', 0, 3));
        for ($i = 1; Branch::where('code', $code = sprintf('%s-%02d', $base, $i))->exists(); $i++) {
            // next number
        }

        return $code;
    }
}
