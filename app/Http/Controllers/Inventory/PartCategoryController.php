<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Concerns\RetiresRecords;
use App\Http\Controllers\Controller;
use App\Models\Part;
use App\Models\PartCategory;
use App\Services\PartTax;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PartCategoryController extends Controller
{
    use RetiresRecords;

    public function index(): Response
    {
        return Inertia::render('Inventory/Categories/Index', [
            'categories' => PartCategory::withCount(['children'])
                ->orderBy('sort_order')->orderBy('name')
                ->get()
                ->map(fn ($c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'code' => $c->code,
                    'parent_id' => $c->parent_id,
                    'is_active' => $c->is_active,
                    'children_count' => $c->children_count,
                    'vat_type' => $c->vat_type,
                    'hs_code' => $c->hs_code,
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:20', 'unique:part_categories,code'],
            'parent_id' => ['nullable', 'exists:part_categories,id'],
        ] + PartTax::rules(), PartTax::MESSAGES);

        $data['code'] = strtoupper($data['code']);
        PartCategory::create($data);

        return back()->with('success', "Category {$data['name']} added.");
    }

    public function update(Request $request, PartCategory $category): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'is_active' => ['required', 'boolean'],
        ] + PartTax::rules(), PartTax::MESSAGES);

        $category->update($data);

        return back()->with('success', "Category {$category->name} updated.");
    }

    public function destroy(PartCategory $category): RedirectResponse
    {
        return $this->retireOrDelete($category, "Category {$category->name}", [
            'part' => Part::withTrashed()->where('category_id', $category->id)->count(),
            'sub-category' => $category->children()->count(),
        ]);
    }
}
