import { useState } from 'react';
import { SlidersHorizontal } from 'lucide-react';
import Select from '@/Components/Select';

const box = 'min-h-[2.625rem] rounded-lg border border-slate-300 bg-white px-3 text-sm';
const YEARS = Array.from({ length: 40 }, (_, i) => new Date().getFullYear() - i);

/** Narrows the till's part list: by car, part type, brand, supplier, shelf and stock. */
export default function SearchFilters({ choices, categories, category, onCategory, value, onChange }) {
    const [open, setOpen] = useState(false);
    const count = Object.values(value).filter(Boolean).length + (category ? 1 : 0);
    const set = (key, v) => onChange({ ...value, [key]: v, ...(key === 'make_id' ? { model_id: '' } : {}) });
    const pick = (key, all, options) => options.length > 0 && (
        <Select value={value[key] ?? ''} onChange={(e) => set(key, e.target.value)} aria-label={all} className={box}>
            <option value="">{all}</option>
            {options.map(([v, text]) => <option key={v} value={v}>{text}</option>)}
        </Select>
    );
    const models = choices.models.filter((m) => !value.make_id || String(m.make_id) === String(value.make_id));

    return (
        <div className="space-y-2">
            <div className="flex flex-wrap items-center gap-2">
                <button type="button" onClick={() => setOpen(!open)} aria-expanded={open} className={`inline-flex items-center gap-2 font-medium text-slate-800 hover:bg-slate-50 ${box}`}>
                    <SlidersHorizontal className="h-4 w-4" />Filters{count > 0 && <span className="rounded-full bg-orange-700 px-2 text-xs text-white">{count}</span>}
                </button>
                <label className="flex items-center gap-2 text-sm text-slate-800">
                    <input type="checkbox" checked={!!value.in_stock} onChange={(e) => set('in_stock', e.target.checked ? '1' : '')} className="rounded border-slate-300 text-orange-600" />
                    In stock only
                </label>
                {count > 0 && <button type="button" onClick={() => { onChange({}); onCategory(null); }} className="rounded-lg px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100">Clear filters</button>}
            </div>
            {open && (
                <div className="flex flex-wrap gap-2">
                    {pick('make_id', 'Any make', choices.makes.map((m) => [m.id, m.name]))}
                    {pick('model_id', 'Any model', models.map((m) => [m.id, m.name]))}
                    {pick('year', 'Any year', YEARS.map((y) => [y, y]))}
                    {pick('engine', 'Any engine', choices.engines.map((e) => [e, e]))}
                    <Select value={category?.id ?? ''} onChange={(e) => onCategory(categories.find((c) => String(c.id) === String(e.target.value)) ?? null)} aria-label="Any part type" className={box}>
                        <option value="">Any part type</option>
                        {categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                    </Select>
                    {pick('brand_id', 'Any brand', choices.brands.map((b) => [b.id, b.name]))}
                    {pick('supplier_id', 'Any supplier', choices.suppliers.map((s) => [s.id, s.name]))}
                    {pick('bin_id', 'Any shelf', choices.bins.map((b) => [b.id, b.code]))}
                </div>
            )}
        </div>
    );
}
