<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\SettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    /** The settings of one module, shown in that module's own menu: part => [menu, groups of the register]. */
    public const PARTS = [
        'sales' => ['sales', ['Sales']], 'purchasing' => ['purchasing', ['Purchasing']], 'stock' => ['inventory', ['Inventory', 'Labels']], 'money' => ['finance', ['Money', 'Currency', 'Tax']], 'workshop' => ['workshop', ['Workshop']],
    ];

    public function __construct(private readonly SettingsService $settings) {}

    public function index(Request $request): Response
    {
        $branchId = $request->integer('branch') ?: null;
        [$menu, $groups] = self::PARTS[$request->route('part')] ?? ['system-admin', null];

        return Inertia::render('Admin/Settings/Index', [
            'settings' => collect($this->settings->all($branchId))->when($groups, fn ($all) => $all->whereIn('group', $groups))->values(),
            'menu' => $menu, 'mayChange' => $request->user()->hasRouteAccess('admin.settings.update'),
            'branches' => Branch::where('status', 'active')->get(['id', 'name']),
            'editingBranchId' => $branchId,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'values' => ['required', 'array', 'min:1'],
        ]);

        $saved = $this->settings->save($data['values'], $data['branch_id'] ?? null, $request->user()->id);

        return back()->with('success', $saved === 1 ? 'Saved.' : "{$saved} settings saved.");
    }

    public function revert(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'key' => ['required', 'string', Rule::in(array_keys(array_filter($this->settings->registry(), fn ($d) => ! ($d['hidden'] ?? false))))],
        ]);

        if ($data['branch_id'] ?? null) {
            $this->settings->revertToGlobal($data['key'], $data['branch_id'], $request->user()->id);

            return back()->with('success', 'This branch follows the business again.');
        }
        $this->settings->reset($data['key'], $request->user()->id);

        return back()->with('success', 'Back to the starting value.');
    }
}
