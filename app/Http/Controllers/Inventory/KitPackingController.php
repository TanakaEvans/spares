<?php

namespace App\Http\Controllers\Inventory;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\Kit;
use App\Models\StockLevel;
use App\Services\BranchContext;
use App\Services\KitAssemblyService;
use App\Services\KitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class KitPackingController extends Controller
{
    public function index(BranchContext $branches, KitService $kits): Response
    {
        $branch = $branches->current()->id;

        return Inertia::render('Inventory/KitPacking', [
            'kits' => Kit::at($branch)->whereNotNull('box_part_id')->with('box:id,part_number,description')->orderBy('name')->get()->map(fn (Kit $k) => [
                'id' => $k->id, 'name' => $k->name, 'box_id' => $k->box_part_id, 'box' => $k->box?->part_number, 'can_make' => $kits->availability($k, $branch)['count'], 'short_part' => $kits->availability($k, $branch)['part'],
                'boxes' => (float) (StockLevel::where('part_id', $k->box_part_id)->where('branch_id', $branch)->first()?->qty_available ?? 0),
            ]),
        ]);
    }

    public function store(Request $request, Kit $kit, KitAssemblyService $packing, BranchContext $branches): RedirectResponse
    {
        $data = $request->validate(['boxes' => ['required', 'integer', 'min:1', 'max:9999'], 'open' => ['boolean']]);
        $open = (bool) ($data['open'] ?? false);
        try {
            $open ? $packing->unpack($kit, $branches->current()->id, (int) $data['boxes'], $request->user()->id) : $packing->pack($kit, $branches->current()->id, (int) $data['boxes'], $request->user()->id);
        } catch (DomainException $e) {
            return back()->withErrors(['boxes' => $e->userMessage()]);
        }

        return back()->with('success', $open ? "{$data['boxes']} opened. The parts are back on the shelf." : "{$data['boxes']} packed and on the shelf.");
    }
}
