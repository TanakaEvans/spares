<?php

namespace App\Services;

use App\Models\ApprovedSupplier;
use App\Models\BinLocation;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Part;
use App\Models\PartBrand;
use App\Models\PartCategory;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\StockLevel;
use App\Models\Supplier;
use App\Models\SupplierPriceList;
use App\Models\UnitOfMeasure;
use App\Models\User;

/** What a file with parts, stock, suppliers or customers may hold, and how each row is saved. Rows match on their own number, so loading again corrects and never doubles. */
class DataLoads
{
    /** Per-entity definitions: friendly labels double as template headers. */
    public function entities(): array
    {
        return [
            'stock' => [
                'label' => 'Parts & Stock',
                'icon' => 'Boxes',
                'listRoute' => 'inventory.stock.index',
                'exportRoute' => 'inventory.stock.export',
                'blurb' => 'Your whole stock in one sheet: each row is a part with its quantity on hand and cost. Selling price, bin and supplier are optional.',
                'fields' => [
                    'part_number' => ['label' => 'Part Number', 'required' => true, 'keywords' => ['part no', 'part number', 'part #', 'sku', 'item code']],
                    'description' => ['label' => 'Description', 'required' => true, 'keywords' => ['desc', 'item name', 'product']],
                    'oem_number' => ['label' => 'OEM Number', 'required' => false, 'keywords' => ['oem', 'genuine']],
                    'barcode' => ['label' => 'Barcode', 'required' => false, 'keywords' => ['barcode', 'ean', 'upc']],
                    'category' => ['label' => 'Category', 'required' => false, 'keywords' => ['categ', 'group']],
                    'brand' => ['label' => 'Brand', 'required' => false, 'keywords' => ['brand', 'manufact']],
                    'unit' => ['label' => 'Unit', 'required' => false, 'keywords' => ['uom', 'measure', 'unit'], 'not' => ['cost', 'price']],
                    'cost_price' => ['label' => 'Cost Price (excl VAT)', 'required' => false, 'keywords' => ['cost', 'buy', 'purchase'], 'not' => ['sell', 'retail']],
                    'selling_price_incl_vat' => ['label' => 'Selling Price (incl VAT)', 'required' => false, 'keywords' => ['incl', 'retail', 'sell'], 'not' => ['cost', 'buy', 'purchase', 'excl']],
                    'selling_price_excl_vat' => ['label' => 'Selling Price (excl VAT)', 'required' => false, 'keywords' => ['excl'], 'not' => ['cost', 'buy', 'purchase']],
                    'qty_on_hand' => ['label' => 'Qty On Hand', 'required' => false, 'keywords' => ['on hand', 'qty', 'quantity', 'stock'], 'not' => ['order', 'minimum', 'maximum']],
                    'bin' => ['label' => 'Bin', 'required' => false, 'keywords' => ['bin', 'shelf', 'location']],
                    'reorder_point' => ['label' => 'Reorder Point', 'required' => false, 'keywords' => ['reorder point', 'reorder level', 'minimum']],
                    'reorder_qty' => ['label' => 'Reorder Qty', 'required' => false, 'keywords' => ['reorder qty', 'order qty']],
                    'supplier' => ['label' => 'Supplier', 'required' => false, 'keywords' => ['supplier', 'vendor']],
                    'hs_code' => ['label' => 'HS Code', 'required' => false, 'keywords' => ['hs code', 'tariff']],
                ],
                'example' => ['Z762', 'Oil filter — Toyota Hilux 2.8 GD-6', '90915-YZZD4', '6001234567890', 'Oil Filters', 'GUD', 'Each', '85.00', '149.00', '', '24', 'A-01-01', '5', '20', 'GUD Distributors', '8421'],
            ],
            'parts' => [
                'label' => 'Parts (catalogue only)',
                'icon' => 'PackageSearch',
                'listRoute' => 'inventory.parts.index',
                'exportRoute' => 'inventory.parts.export',
                'blurb' => 'Catalogue entries without quantities. Use Parts & Stock if you also have stock on hand.',
                'fields' => [
                    'part_number' => ['label' => 'Part Number', 'required' => true, 'keywords' => ['part no', 'part number', 'part #', 'sku', 'item code']],
                    'description' => ['label' => 'Description', 'required' => true, 'keywords' => ['desc', 'item name', 'product']],
                    'oem_number' => ['label' => 'OEM Number', 'required' => false, 'keywords' => ['oem', 'genuine']],
                    'category' => ['label' => 'Category', 'required' => false, 'keywords' => ['categ', 'group']],
                    'brand' => ['label' => 'Brand', 'required' => false, 'keywords' => ['brand', 'manufact']],
                    'unit' => ['label' => 'Unit', 'required' => false, 'keywords' => ['uom', 'measure', 'unit'], 'not' => ['cost', 'price']],
                ],
                'example' => ['Z762', 'Oil filter — Toyota Hilux 2.8 GD-6', '90915-YZZD4', 'Oil Filters', 'GUD', 'Each'],
            ],
            'catalogue' => [
                'label' => 'Supplier Catalogue',
                'icon' => 'BookOpen',
                'listRoute' => 'inventory.parts.index',
                'exportRoute' => 'inventory.parts.export',
                'blurb' => 'A wholesaler\'s full product listing (item code, category, application, spec, unit) — no prices or stock needed. Every item becomes a searchable part linked to that supplier; upload next month\'s list to update it.',
                'fields' => SupplierCatalogueImportService::FIELDS,
                'example' => SupplierCatalogueImportService::EXAMPLE,
                'needsSupplier' => true,
            ],
            'suppliers' => [
                'label' => 'Suppliers',
                'icon' => 'Truck',
                'listRoute' => 'suppliers.index',
                'exportRoute' => 'suppliers.export',
                'blurb' => 'Who you buy from. Leave the supplier number blank and the system assigns one.',
                'fields' => [
                    'name' => ['label' => 'Supplier Name', 'required' => true, 'keywords' => ['name', 'supplier', 'company']],
                    'supplier_number' => ['label' => 'Supplier Number (blank = auto)', 'required' => false, 'keywords' => ['number', 'account', 'code']],
                    'type' => ['label' => 'Type (local/import/manufacturer)', 'required' => false, 'keywords' => ['type']],
                    'phone' => ['label' => 'Phone', 'required' => false, 'keywords' => ['phone', 'tel', 'cell']],
                    'email' => ['label' => 'Email', 'required' => false, 'keywords' => ['email', 'mail']],
                    'city' => ['label' => 'City', 'required' => false, 'keywords' => ['city', 'town']],
                    'lead_time_days' => ['label' => 'Lead Time (days)', 'required' => false, 'keywords' => ['lead']],
                    'payment_terms_days' => ['label' => 'Payment Terms (days)', 'required' => false, 'keywords' => ['terms']],
                ],
                'example' => ['GUD Distributors', '', 'local', '+27 15 123 4567', 'orders@gud.example', 'Polokwane', '3', '30'],
            ],
            'customers' => [
                'label' => 'Customers',
                'icon' => 'Users',
                'listRoute' => 'customers.index',
                'exportRoute' => 'customers.export',
                'blurb' => 'Account and regular customers. Walk-in cash sales need no customer record.',
                'fields' => [
                    'name' => ['label' => 'Customer Name', 'required' => true, 'keywords' => ['name', 'customer', 'company']],
                    'customer_number' => ['label' => 'Customer Number (blank = auto)', 'required' => false, 'keywords' => ['number', 'account', 'code']],
                    'type' => ['label' => 'Type (individual/business/fleet/dealer)', 'required' => false, 'keywords' => ['type']],
                    'phone' => ['label' => 'Phone', 'required' => false, 'keywords' => ['phone', 'tel', 'cell']],
                    'email' => ['label' => 'Email', 'required' => false, 'keywords' => ['email', 'mail']],
                    'city' => ['label' => 'City', 'required' => false, 'keywords' => ['city', 'town']],
                    'credit_limit' => ['label' => 'Credit Limit', 'required' => false, 'keywords' => ['credit', 'limit']],
                    'payment_terms_days' => ['label' => 'Payment Terms (days)', 'required' => false, 'keywords' => ['terms']],
                ],
                'example' => ['Hilltop Taxi Association', '', 'fleet', '+27 76 000 0000', 'accounts@example.com', 'Bochum', '5000', '30'],
            ],
        ];
    }

    /** Does the work of one row; the same rules for a file from the screen and one that comes by itself. @return callable(array<string,?string>):string */
    public function persister(string $entity, Branch $branch, int $importId, ?User $by): callable
    {
        $sequences = app(NumberSequenceService::class);
        $vat = app(PricingService::class)->vatRate();

        return match ($entity) {
            'stock' => fn (array $v) => $this->persistStock($v, $branch, $vat, $sequences, app(StockLedgerService::class), $importId, $by?->id),
            'parts' => fn (array $v) => $this->persistPart($v),
            'suppliers' => fn (array $v) => $this->persistSupplier($v, $sequences),
            'customers' => fn (array $v) => $this->persistCustomer($v, $sequences, $by),
        };
    }

    /** Parts & Stock: part → price → opening stock (via the ledger) → bin/reorder → supplier link. */
    private function persistStock(array $v, Branch $branch, float $vat, NumberSequenceService $sequences, StockLedgerService $ledger, int $importId, ?int $userId): string
    {
        $outcome = $this->persistPart($v);
        $part = Part::where('part_number', $v['part_number'])->firstOrFail();

        $hs = preg_replace('/\D/', '', (string) ($v['hs_code'] ?? ''));
        if ($hs !== '') {
            if (! in_array(strlen($hs), [4, 8], true)) {
                throw new \RuntimeException("{$part->part_number}: ".PartTax::MESSAGES['hs_code.regex']);
            }
            $part->update(['hs_code' => $hs]);
        }

        if (($v['barcode'] ?? '') !== '' && $part->barcode_ean !== $v['barcode']) {
            $part->update(['barcode_ean' => $v['barcode']]);
        }

        // Selling price → default retail list (stored VAT-exclusive).
        $excl = $this->num($v['selling_price_excl_vat'] ?? null);
        $incl = $this->num($v['selling_price_incl_vat'] ?? null);
        if ($excl <= 0 && $incl > 0) {
            $excl = round($incl / (1 + app(PricingService::class)->rateFor($part->id, $vat) / 100), 2);
        }
        if ($excl > 0) {
            $retail = PriceList::where('is_default', true)->first();
            if ($retail) {
                PriceListItem::updateOrCreate(['price_list_id' => $retail->id, 'part_id' => $part->id], ['price' => $excl]);
            }
        }

        // Opening stock — through the ledger, once. A part that already has stock is left alone.
        $qty = $this->num($v['qty_on_hand'] ?? null);
        $cost = $this->num($v['cost_price'] ?? null);
        $level = StockLevel::where('part_id', $part->id)->where('branch_id', $branch->id)->first();
        if ($qty > 0 && (! $level || (float) $level->qty_on_hand <= 0)) {
            if ($cost <= 0) {
                throw new \RuntimeException("{$part->part_number}: a cost price is needed to load {$qty} on hand.");
            }
            $ledger->post($part->id, $branch, 'OPENING_BALANCE', $qty, $cost, 'DataImport', $importId, 'Opening stock upload', $userId);
            $level = StockLevel::where('part_id', $part->id)->where('branch_id', $branch->id)->first();
        }

        // Bin + reorder levels (non-movement attributes).
        $attrs = [];
        if (($v['bin'] ?? '') !== '') {
            $attrs['bin_location_id'] = BinLocation::firstOrCreate(['branch_id' => $branch->id, 'code' => strtoupper($v['bin'])], ['is_active' => true])->id;
        }
        if (($v['reorder_point'] ?? '') !== '') {
            $attrs['reorder_point'] = $this->num($v['reorder_point']);
        }
        if (($v['reorder_qty'] ?? '') !== '') {
            $attrs['reorder_qty'] = $this->num($v['reorder_qty']);
        }
        if ($attrs !== []) {
            $level ??= StockLevel::firstOrCreate(['part_id' => $part->id, 'branch_id' => $branch->id], ['qty_on_hand' => 0, 'average_cost' => 0]);
            $level->forceFill($attrs)->save();
        }

        // Preferred supplier + a cost on their active price list.
        if (($v['supplier'] ?? '') !== '') {
            $supplier = Supplier::where('name', $v['supplier'])->first()
                ?? Supplier::create(['supplier_number' => $sequences->next('supplier'), 'name' => $v['supplier'], 'type' => 'local', 'is_active' => true]);
            ApprovedSupplier::where('part_id', $part->id)->where('supplier_id', '!=', $supplier->id)->update(['is_preferred' => false]);
            ApprovedSupplier::updateOrCreate(['part_id' => $part->id, 'supplier_id' => $supplier->id], ['is_preferred' => true]);
            if ($cost > 0) {
                $list = SupplierPriceList::firstOrCreate(['supplier_id' => $supplier->id, 'status' => 'active'],
                    ['name' => 'Uploaded costs', 'effective_date' => now()->toDateString()]);
                $list->items()->updateOrCreate(['part_id' => $part->id], ['supplier_part_number' => $part->part_number, 'description' => $part->description, 'cost_price' => $cost]);
            }
        }

        return $outcome;
    }

    private function persistPart(array $v): string
    {
        if (($v['part_number'] ?? '') === '') {
            throw new \RuntimeException('Part number is empty.');
        }

        $existing = Part::where('part_number', $v['part_number'])->first();
        $brandId = ($v['brand'] ?? '') !== '' ? $this->brandId($v['brand']) : null;
        $category = ($v['category'] ?? '') !== '' ? PartCategory::where('name', $v['category'])->first() : null;
        $unit = ($v['unit'] ?? '') !== ''
            ? UnitOfMeasure::where('name', $v['unit'])->orWhere('abbreviation', $v['unit'])->first()
            : null;

        if ($existing) {
            $existing->update(array_filter([
                'description' => $v['description'] ?: null,
                'oem_number' => $v['oem_number'] ?: null,
                'brand_id' => $brandId,
                'category_id' => $category?->id,
                'unit_id' => $unit?->id,
            ], fn ($x) => $x !== null));

            return 'updated';
        }

        if (($v['description'] ?? '') === '') {
            throw new \RuntimeException("{$v['part_number']}: a new part needs a description.");
        }
        $category ??= PartCategory::orderBy('sort_order')->first();
        $unit ??= UnitOfMeasure::where('name', 'Each')->orWhere('abbreviation', 'ea')->first() ?? UnitOfMeasure::orderBy('id')->first();
        if (! $category || ! $unit) {
            throw new \RuntimeException('No category/unit available — seed reference data first.');
        }

        Part::create([
            'part_number' => $v['part_number'],
            'description' => $v['description'],
            'oem_number' => $v['oem_number'] ?: null,
            'category_id' => $category->id,
            'brand_id' => $brandId,
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);

        return 'created';
    }

    private function persistSupplier(array $v, NumberSequenceService $sequences): string
    {
        if (($v['name'] ?? '') === '') {
            throw new \RuntimeException('Supplier name is empty.');
        }
        $type = in_array(strtolower($v['type'] ?? ''), ['local', 'import', 'manufacturer'], true) ? strtolower($v['type']) : 'local';
        $attrs = [
            'name' => $v['name'], 'type' => $type,
            'phone' => $v['phone'] ?: null, 'email' => $v['email'] ?: null, 'city' => $v['city'] ?: null,
            'lead_time_days' => (int) $this->num($v['lead_time_days'] ?? null),
            'payment_terms_days' => (int) $this->num($v['payment_terms_days'] ?? null),
            'is_active' => true,
        ];

        $existing = ($v['supplier_number'] ?? '') !== ''
            ? Supplier::where('supplier_number', $v['supplier_number'])->first()
            : Supplier::where('name', $v['name'])->first();
        if ($existing) {
            $existing->update($attrs);

            return 'updated';
        }
        $attrs['supplier_number'] = ($v['supplier_number'] ?? '') !== '' ? $v['supplier_number'] : $sequences->next('supplier');
        Supplier::create($attrs);

        return 'created';
    }

    private function persistCustomer(array $v, NumberSequenceService $sequences, ?User $by): string
    {
        if (($v['name'] ?? '') === '') {
            throw new \RuntimeException('Customer name is empty.');
        }
        $type = in_array(strtolower($v['type'] ?? ''), ['individual', 'business', 'fleet', 'dealer'], true) ? strtolower($v['type']) : 'individual';
        $attrs = [
            'name' => $v['name'], 'type' => $type,
            'phone' => $v['phone'] ?: null, 'email' => $v['email'] ?: null, 'city' => $v['city'] ?: null,
            'credit_limit' => $this->num($v['credit_limit'] ?? null),
            'payment_terms_days' => (int) $this->num($v['payment_terms_days'] ?? null),
            'is_active' => true,
        ];

        $existing = ($v['customer_number'] ?? '') !== ''
            ? Customer::where('customer_number', $v['customer_number'])->first()
            : Customer::where('name', $v['name'])->where('is_walk_in', false)->first();
        $limits = app(CreditLimits::class);
        [$wanted, $old] = [(float) $attrs['credit_limit'], (float) $existing?->credit_limit];
        $waits = $limits->waits($wanted, $old, $by);
        $attrs['credit_limit'] = $limits->now($wanted, $old, $by);
        if ($existing) {
            $existing->update($attrs);
            $waits && $limits->ask($existing, $wanted, $by);

            return 'updated';
        }
        $attrs['customer_number'] = ($v['customer_number'] ?? '') !== '' ? $v['customer_number'] : $sequences->next('customer');
        $customer = Customer::create($attrs);
        $waits && $limits->ask($customer, $wanted, $by);

        return 'created';
    }

    /** Find a brand by name, or create it with a short unique code (brands need one). */
    private function brandId(string $name): int
    {
        $brand = PartBrand::where('name', $name)->first();
        if ($brand) {
            return $brand->id;
        }
        $base = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $name), 0, 8)) ?: 'BRAND';
        $code = $base;
        for ($n = 2; PartBrand::where('code', $code)->exists(); $n++) {
            $code = substr($base, 0, 6).$n;
        }

        return PartBrand::create(['name' => $name, 'code' => $code])->id;
    }

    private function num(?string $raw): float
    {
        return (float) preg_replace('/[^0-9.\-]/', '', str_replace(',', '', (string) $raw));
    }
}
