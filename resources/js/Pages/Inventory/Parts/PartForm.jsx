import { useFeatures } from '@/lib/can';
import MoreFields from '@/Components/MoreFields';
import UnsavedChanges from '@/Components/UnsavedChanges';
import FormField from '@/Components/FormField';
import TaxFields from '@/Components/TaxFields';
import Select from '@/Components/Select';

// The one part create/edit form (used by Create.jsx and Edit.jsx).
export default function PartForm({ data, setData, errors, categories, brands, units, onSubmit, processing, submitLabel, isDirty }) {
    const { has: on } = useFeatures();
    const input = 'w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-orange-500 focus:ring-orange-500';

    return (
        <form onSubmit={onSubmit} className="space-y-5">
            <UnsavedChanges when={isDirty && !processing} />
            <div className="grid grid-cols-1 gap-4 rounded-xl border border-slate-200 bg-white p-6 md:grid-cols-2">
                    <FormField label="Part number" htmlFor="pf-number" required error={errors.part_number} help="The number you use to find it">
                        <input id="pf-number" value={data.part_number} onChange={(e) => setData('part_number', e.target.value.toUpperCase())} className={`${input} font-mono`} />
                    </FormField>
                    <FormField label="Part type" htmlFor="pf-cat" required error={errors.category_id}>
                        <Select id="pf-cat" value={data.category_id ?? ''} onChange={(e) => setData('category_id', e.target.value)} className={input}>
                            <option value="">Select…</option>
                            {categories.map((c) => (
                                <option key={c.id} value={c.id}>{c.parent_id ? '  ' : ''}{c.name}</option>
                            ))}
                        </Select>
                    </FormField>
                    <FormField label="Description" htmlFor="pf-desc" required error={errors.description} className="md:col-span-2">
                        <input id="pf-desc" value={data.description} onChange={(e) => setData('description', e.target.value)} className={input} />
                    </FormField>
                    <FormField label="Brand" htmlFor="pf-brand" error={errors.brand_id}>
                        <Select id="pf-brand" value={data.brand_id ?? ''} onChange={(e) => setData('brand_id', e.target.value)} className={input}>
                            <option value="">—</option>
                            {brands.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                        </Select>
                    </FormField>
                    <FormField label="Sold by" htmlFor="pf-unit" required error={errors.unit_id}>
                        <Select id="pf-unit" value={data.unit_id ?? ''} onChange={(e) => setData('unit_id', e.target.value)} className={input}>
                            <option value="">Select…</option>
                            {units.map((u) => <option key={u.id} value={u.id}>{u.name} ({u.abbreviation})</option>)}
                        </Select>
                    </FormField>
            </div>

            <MoreFields hint="Maker's number, barcode, how we buy it, deposit, VAT, notes" errors={errors} fields={['vat_type', 'hs_code', 'oem_number', 'barcode_ean', 'short_description', 'weight_kg', 'notes', 'deposit_amount', 'buy_unit_id', 'buy_factor']}>
                <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <FormField label="Maker's number (OEM)" htmlFor="pf-oem" error={errors.oem_number}>
                        <input id="pf-oem" value={data.oem_number ?? ''} onChange={(e) => setData('oem_number', e.target.value.toUpperCase())} className={`${input} font-mono`} />
                    </FormField>
                    <FormField label="Barcode (EAN)" htmlFor="pf-ean" error={errors.barcode_ean}>
                        <input id="pf-ean" value={data.barcode_ean ?? ''} onChange={(e) => setData('barcode_ean', e.target.value)} className={`${input} font-mono`} />
                    </FormField>
                    <FormField label="Short name" htmlFor="pf-short" error={errors.short_description} help="For labels and the till">
                        <input id="pf-short" value={data.short_description ?? ''} onChange={(e) => setData('short_description', e.target.value)} maxLength={100} className={input} />
                    </FormField>
                    <FormField label="Weight (kg)" htmlFor="pf-weight" error={errors.weight_kg}>
                        <input id="pf-weight" type="number" step="0.001" value={data.weight_kg ?? ''} onChange={(e) => setData('weight_kg', e.target.value)} className={`${input} text-right tabular-nums`} />
                    </FormField>
                    {on('stock.bulk_units') && (
                        <div className="grid gap-4 sm:grid-cols-2 md:col-span-2">
                            <FormField label="We buy it by the" htmlFor="pf-buy" error={errors.buy_unit_id} help="Only when it is not the way we sell it, such as a drum">
                                <Select id="pf-buy" value={data.buy_unit_id ?? ''} onChange={(e) => setData((d) => ({ ...d, buy_unit_id: e.target.value, buy_factor: e.target.value ? d.buy_factor : '' }))} className={input}>
                                    <option value="">Same as we sell it</option>
                                    {units.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
                                </Select>
                            </FormField>
                            {data.buy_unit_id && <FormField label={`How many ${units.find((u) => String(u.id) === String(data.unit_id))?.name?.toLowerCase() ?? 'units'} in one ${units.find((u) => String(u.id) === String(data.buy_unit_id))?.name?.toLowerCase()}`} htmlFor="pf-factor" required error={errors.buy_factor}>
                                <input id="pf-factor" type="number" min="0.01" step="any" value={data.buy_factor ?? ''} onChange={(e) => setData('buy_factor', e.target.value)} className={input} />
                            </FormField>}
                        </div>
                    )}
                    {on('sales.cores') && <FormField label="Deposit until the old one comes in" htmlFor="pf-deposit" error={errors.deposit_amount} help="Batteries, starters, calipers. Leave empty for none">
                        <input id="pf-deposit" type="number" min="0" step="0.01" value={data.deposit_amount ?? ''} onChange={(e) => setData('deposit_amount', e.target.value)} className={input} />
                    </FormField>}
                    <TaxFields data={data} setData={setData} errors={errors} above="the part type" />
                    <div className="flex flex-wrap items-end gap-6 md:col-span-2">
                        <label className="flex items-center gap-2 text-sm text-slate-700">
                            <input type="checkbox" checked={!!data.sold_by_measure} onChange={(e) => setData('sold_by_measure', e.target.checked)} />
                            Sold by measure (half a litre, 2.5 metres)
                        </label>
                        <label className="flex items-center gap-2 text-sm text-slate-700">
                            <input type="checkbox" checked={!!data.is_oem} onChange={(e) => setData('is_oem', e.target.checked)} className="rounded border-slate-300 text-orange-600 focus:ring-orange-500" />
                            Made by the car's own maker
                        </label>
                        <label className="flex items-center gap-2 text-sm text-slate-700">
                            <input type="checkbox" checked={!!data.is_active} onChange={(e) => setData('is_active', e.target.checked)} className="rounded border-slate-300 text-orange-600 focus:ring-orange-500" />
                            We sell this part
                        </label>
                    </div>
                </div>
                <FormField label="Notes" htmlFor="pf-notes" error={errors.notes}>
                    <textarea id="pf-notes" rows={3} value={data.notes ?? ''} onChange={(e) => setData('notes', e.target.value)} className={input} />
                </FormField>
            </MoreFields>

            <div className="flex justify-end gap-3">
                <button
                    type="button"
                    onClick={() => window.history.back()}
                    className="rounded-lg px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100"
                >
                    Cancel
                </button>
                <button
                    type="submit"
                    disabled={processing}
                    className="rounded-lg bg-orange-700 px-5 py-2.5 text-sm font-medium text-white hover:bg-orange-800 disabled:opacity-40 transition-colors"
                >
                    {processing ? 'Saving…' : submitLabel}
                </button>
            </div>
        </form>
    );
}
