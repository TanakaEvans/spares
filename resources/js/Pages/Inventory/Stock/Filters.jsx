import { useState } from 'react';
import Select from '@/Components/Select';

const box = 'min-h-[2.625rem] rounded-lg border border-slate-300 bg-white px-3 text-sm';
const STATES = [['in', 'Can be sold'], ['out', 'Out of stock'], ['low', 'Running low'], ['negative', 'Below nothing'], ['reserved', 'Kept aside for someone'], ['no_shelf', 'No shelf yet']];
const STILL = [[30, 'Not sold in 30 days'], [90, 'Not sold in 90 days'], [180, 'Not sold in 6 months'], [365, 'Not sold in a year']];

/** A number filter that waits until it is left or Enter is pressed. */
function Quantity({ label, value, onSet }) {
    const [typed, setTyped] = useState(value ?? '');
    const set = () => String(typed) !== String(value ?? '') && onSet(typed);
    return <input type="number" value={typed} placeholder={label} aria-label={label} onChange={(e) => setTyped(e.target.value)} onBlur={set} onKeyDown={(e) => e.key === 'Enter' && set()} className={`w-32 ${box}`} />;
}

export default function StockFilterBar({ filters, filter, branches, categories, brands, suppliers, bins }) {
    const pick = (key, all, options) => (
        <Select value={filters[key] ?? ''} onChange={(e) => filter({ [key]: e.target.value })} aria-label={all} className={box}>
            <option value="">{all}</option>
            {options.map(([value, text]) => <option key={value} value={value}>{text}</option>)}
        </Select>
    );
    const active = ['state', 'category_id', 'brand_id', 'supplier_id', 'bin_id', 'qty_min', 'qty_max', 'still_days', 'branch_id', 'below_reorder'].filter((k) => filters[k]);

    return (
        <div className="flex flex-wrap items-center gap-3">
            {branches.length > 1 && pick('branch_id', 'My branch', branches.map((b) => [b.id, b.name]))}
            {pick('state', 'Any stock', STATES)}
            {pick('category_id', 'All part types', categories)}
            {pick('brand_id', 'All brands', brands)}
            {pick('supplier_id', 'All suppliers', suppliers.map((s) => [s.id, s.name]))}
            {pick('bin_id', 'All shelves', bins.map((b) => [b.id, b.code]))}
            {pick('still_days', 'Sold or not', STILL)}
            <Quantity key={`min-${filters.qty_min ?? ''}`} label="At least" value={filters.qty_min} onSet={(v) => filter({ qty_min: v })} />
            <Quantity key={`max-${filters.qty_max ?? ''}`} label="At most" value={filters.qty_max} onSet={(v) => filter({ qty_max: v })} />
            {active.length > 0 && (
                <button type="button" onClick={() => filter(Object.fromEntries(active.map((k) => [k, ''])))} className="min-h-[2.625rem] rounded-lg px-3 text-sm font-medium text-slate-700 hover:bg-slate-100">
                    Clear filters
                </button>
            )}
        </div>
    );
}
