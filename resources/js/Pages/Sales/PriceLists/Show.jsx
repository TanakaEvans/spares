import { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { day, today } from '@/lib/local';
import { Star, Trash2 } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/sales';
import DataTable from '@/Components/DataTable';
import SearchInput from '@/Components/SearchInput';
import EntityLink from '@/Components/EntityLink';
import PartPicker from '@/Components/Sales/PartPicker';
import { fmt, inclPrice, rateOf } from '@/Components/Pos/posMath';
import FindRows from '@/Components/FindRows';

function PriceCell({ priceList, item }) {
    const [value, setValue] = useState(item.price);
    const [saving, setSaving] = useState(false);

    function save() {
        if (Number(value) === Number(item.price)) return;
        setSaving(true);
        router.patch(route('sales.price-lists.items.update', [priceList.id, item.id]), { price: value }, {
            preserveScroll: true, preserveState: true, onFinish: () => setSaving(false),
        });
    }

    return (
        <input
            type="number" step="0.01" min="0" value={value}
            aria-label={`Price for ${item.part_number}`}
            onChange={(e) => setValue(e.target.value)}
            onBlur={save}
            onKeyDown={(e) => e.key === 'Enter' && e.currentTarget.blur()}
            className={`w-28 rounded border px-2 py-1 text-right tabular-nums ${saving ? 'border-orange-300 bg-orange-50' : 'border-slate-300'}`}
        />
    );
}

/** Price entry for the part just picked — posts on Set / Enter. */
function PendingPriceCell({ priceList, part, onDone }) {
    const [price, setPrice] = useState(part.price || '');
    const [saving, setSaving] = useState(false);

    function set() {
        if (!price) return;
        setSaving(true);
        router.post(route('sales.price-lists.items.store', priceList.id), { part_id: part.id, price }, {
            preserveScroll: true, onFinish: () => { setSaving(false); onDone(); },
        });
    }

    return (
        <div className="inline-flex items-center gap-2">
            <input type="number" step="0.01" min="0" value={price} onChange={(e) => setPrice(e.target.value)} autoFocus
                aria-label={`Set price for ${part.part_number}`} placeholder="0.00" onKeyDown={(e) => e.key === 'Enter' && set()}
                className="w-24 rounded border border-slate-300 px-2 py-1 text-right tabular-nums" />
            <button onClick={set} disabled={saving || !price} className="rounded-lg bg-orange-700 px-3 py-1 text-xs font-medium text-white hover:bg-orange-800 disabled:opacity-40">Set</button>
        </div>
    );
}

function UnpricedRow({ priceList, part }) {
    const [price, setPrice] = useState('');
    const [saving, setSaving] = useState(false);

    function set() {
        if (!price) return;
        setSaving(true);
        router.post(route('sales.price-lists.items.store', priceList.id), { part_id: part.id, price }, {
            preserveScroll: true, onFinish: () => setSaving(false),
        });
    }

    return (
        <tr>
            <td className="px-4 py-2"><EntityLink type="part" id={part.id} label={part.part_number} mono className="font-semibold" /><span className="block text-xs text-slate-600">{part.description}</span></td>
            <td className="px-4 py-2 text-right">
                <div className="inline-flex items-center gap-2">
                    <input type="number" step="0.01" min="0" value={price} onChange={(e) => setPrice(e.target.value)}
                        aria-label={`Set price for ${part.part_number}`} placeholder="0.00"
                        className="w-24 rounded border border-slate-300 px-2 py-1 text-right tabular-nums" />
                    <button onClick={set} disabled={saving || !price} className="rounded-lg bg-orange-700 px-3 py-1 text-xs font-medium text-white hover:bg-orange-800 disabled:opacity-40">Set</button>
                </div>
            </td>
        </tr>
    );
}

/** New prices that start on a later day. */
function Planned({ priceList, planned, vatRate }) {
    const { errors } = usePage().props;
    const [form, setForm] = useState({ from_day: '', percent: '', price: '' });
    const [part, setPart] = useState(null);
    const input = 'min-h-11 rounded-lg border border-slate-300 bg-white px-3 text-base';
    const save = (e) => {
        e.preventDefault();
        router.post(route('sales.price-lists.planned.store', priceList.id), part ? { from_day: form.from_day, part_id: part.id, price: form.price } : { from_day: form.from_day, percent: form.percent }, { preserveScroll: true, onSuccess: () => { setForm({ ...form, percent: '', price: '' }); setPart(null); } });
    };
    const back = (d, id) => router.delete(route('sales.price-lists.planned.destroy', priceList.id), { data: { from_day: d, id }, preserveScroll: true });
    const wrong = errors.from_day || errors.percent || errors.price;

    return (
        <section className="space-y-4 rounded-xl border border-slate-200 bg-white p-5">
            <h2 className="text-lg font-semibold text-slate-900">New prices from a later day</h2>
            {planned.map((p) => (
                <details key={p.day} className="rounded-lg border border-slate-200 p-3 text-base">
                    <summary className="cursor-pointer font-medium">{day(p.day)}: {p.count} {p.count === 1 ? 'price' : 'prices'}</summary>
                    <ul className="mt-2 divide-y divide-slate-200">{p.some.map((i) => <li key={i.id} className="flex flex-wrap items-center gap-3 py-2"><span className="min-w-0 flex-1"><EntityLink type="part" id={i.part_id} label={i.part_number} mono /> {i.description}</span><span className="tabular-nums">{fmt(i.price)}</span><button type="button" onClick={() => back(p.day, i.id)} className="min-h-11 text-orange-800 underline">Take back</button></li>)}</ul>
                    {p.count > p.some.length && <p className="py-2 text-slate-600">And {p.count - p.some.length} more.</p>}
                    <button type="button" onClick={() => back(p.day)} className="mt-1 min-h-11 text-orange-800 underline">Take all of this day back</button>
                </details>
            ))}
            <form onSubmit={save} className="space-y-3">
                {part ? <p className="flex items-center gap-3 text-base"><span className="font-mono font-semibold">{part.part_number}</span> {part.description} <button type="button" onClick={() => setPart(null)} className="min-h-11 text-orange-800 underline">The whole list instead</button></p>
                    : <PartPicker vatRate={vatRate} onPick={(p) => setPart(p)} placeholder="One part only? Search it here. Leave empty for the whole list." />}
                <div className="flex flex-wrap items-end gap-3 text-base">
                    <label>From<input type="date" min={today()} required value={form.from_day} onChange={(e) => setForm({ ...form, from_day: e.target.value })} className={`mt-1 block ${input}`} /></label>
                    {part ? <label>Price before VAT<input type="number" min="0" step="0.01" required value={form.price} onChange={(e) => setForm({ ...form, price: e.target.value })} className={`mt-1 block w-36 text-right ${input}`} /></label>
                        : <label>All prices up by (%)<input type="number" min="-90" max="500" step="0.01" required value={form.percent} onChange={(e) => setForm({ ...form, percent: e.target.value })} className={`mt-1 block w-36 text-right ${input}`} /></label>}
                    <button type="submit" className="min-h-11 rounded-lg border border-slate-300 bg-white px-4 font-medium text-slate-800 hover:bg-slate-50">Plan it</button>
                </div>
                {wrong && <p role="alert" className="text-base text-red-700">{wrong}</p>}
            </form>
        </section>
    );
}

export default function PriceListShow({ priceList, items, vatRate, filters, planned = [], unpricedParts }) {
    const [pending, setPending] = useState(null);

    function removeItem(item) {
        router.delete(route('sales.price-lists.items.destroy', [priceList.id, item.id]), { preserveScroll: true });
    }

    const rows = pending ? [{ id: 'new', part: pending }, ...items.data] : items.data;

    return (
        <ModuleLayout
            navConfig={navConfig}
            title={priceList.name}
            breadcrumbs={[
                { label: 'Sell', href: route('modules.show', 'sales') },
                { label: 'Price Lists', href: route('sales.price-lists.index') },
                { label: priceList.name },
            ]}
        >
            <Head title={priceList.name} />

            <div className="max-w-4xl space-y-6">
                <div className="flex items-center gap-3">
                    <h1 className="inline-flex items-center gap-2 text-xl font-semibold text-slate-900">
                        {priceList.is_default && <Star className="w-5 h-5 text-amber-400 fill-amber-400" />}
                        {priceList.name}
                    </h1>
                    <span className="capitalize text-sm text-slate-600">{priceList.type}</span>
                    {!priceList.is_active && <span className="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-500">inactive</span>}
                </div>

                <div className="rounded-xl border border-slate-100 bg-white p-4">
                    <label className="mb-1.5 block text-xs font-medium text-slate-500">Add a part to this list — the suggested price is the default list price</label>
                    <PartPicker vatRate={vatRate} onPick={(p) => setPending(p)}
                        placeholder="Search part to price on this list…" />
                </div>

                <div className="space-y-3">
                    <div className="flex items-center justify-between">
                        <h2 className="text-base font-semibold text-slate-900">Priced parts</h2>
                        <SearchInput
                            id="pl-search"
                            value={filters.search ?? ''}
                            onSearch={(s) => router.get(route('sales.price-lists.show', priceList.id), s ? { search: s } : {}, { preserveState: true, replace: true })}
                            placeholder="Filter parts…"
                            className="w-64"
                        />
                    </div>
                    <DataTable
                        columns={[
                            { key: 'part_number', label: 'Part', render: (i) => i.id === 'new'
                                ? <><EntityLink type="part" id={i.part.id} label={i.part.part_number} mono className="font-semibold" /><span className="block text-xs text-slate-600">{i.part.description}</span></>
                                : <><EntityLink type="part" id={i.part_id} label={i.part_number} mono className="font-semibold" /><span className="block text-xs text-slate-600">{i.description}</span></> },
                            { key: 'incl', label: vatRate > 0 ? 'Incl VAT' : 'Customer pays', align: 'right', render: (i) => (
                                <span className="tabular-nums text-slate-600">
                                    {i.id === 'new' ? (i.part.price ? fmt(inclPrice(i.part.price, rateOf(i.part, vatRate))) : '—') : fmt(inclPrice(i.price, rateOf(i, vatRate)))}
                                </span>
                            ) },
                            { key: 'price', label: 'Price (excl)', align: 'right', render: (i) => i.id === 'new'
                                ? <PendingPriceCell priceList={priceList} part={i.part} onDone={() => setPending(null)} />
                                : <PriceCell priceList={priceList} item={i} /> },
                            { key: 'actions', label: '', align: 'right', render: (i) => i.id === 'new'
                                ? <button onClick={() => setPending(null)} className="text-xs text-slate-600 hover:text-slate-600">Cancel</button>
                                : <button onClick={() => removeItem(i)} aria-label="Remove price" className="p-1 rounded text-slate-500 hover:text-red-600 hover:bg-red-50"><Trash2 className="w-4 h-4" /></button> },
                        ]}
                        rows={rows}
                        pagination={items}
                        emptyTitle="No prices yet"
                        emptyMessage="Add part prices below, or import them per supplier from the Suppliers module."
                    />
                </div>

                <Planned priceList={priceList} planned={planned} vatRate={vatRate} />

                {priceList.is_default && unpricedParts.length > 0 && (
                    <div className="rounded-xl border border-amber-200 bg-amber-50/40 overflow-hidden">
                        <div className="px-4 py-3 border-b border-amber-200 bg-amber-50">
                            <h2 className="text-sm font-semibold text-amber-800">Unpriced parts ({unpricedParts.length})</h2>
                            <p className="text-xs text-amber-700">These active parts have no retail price and are blocked from sale until priced.</p>
                        </div>
                        <FindRows><table className="w-full text-sm">
                            <tbody className="divide-y divide-amber-100">
                                {unpricedParts.map((p) => <UnpricedRow key={p.id} priceList={priceList} part={p} />)}
                            </tbody>
                        </table></FindRows>
                    </div>
                )}
            </div>
        </ModuleLayout>
    );
}
