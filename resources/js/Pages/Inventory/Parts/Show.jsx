import { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowRight, Barcode, Pencil, Plus, Trash2 } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/inventory';
import EntityLink from '@/Components/EntityLink';
import FormField from '@/Components/FormField';
import MoneyDisplay from '@/Components/MoneyDisplay';
import RelatedLinks from '@/Components/RelatedLinks';
import StatusBadge from '@/Components/StatusBadge';
import Select from '@/Components/Select';
import FindRows from '@/Components/FindRows';
import { place } from '@/lib/local';
import { useDeleteRecord } from '@/lib/records';

const TABS = ['Stock', 'Prices', 'Movements', 'Cars it fits', 'Matching numbers', 'Replacement'];

// Ledger reference → EntityLink type is resolved server-side (PartController::recentMovements);
// the page only renders what it is handed.
const MOVEMENT_TYPE_LABEL = {
    PURCHASE_RECEIPT: 'Goods received', SALE: 'Sold', RETURN_IN: 'Returned in', RETURN_OUT: 'Returned to supplier',
    ADJUSTMENT_IN: 'Correction +', ADJUSTMENT_OUT: 'Correction −', TRANSFER_IN: 'Transfer in', TRANSFER_OUT: 'Transfer out',
    OPENING_BALANCE: 'Opening balance', JOB_CARD_OUT: 'Issued to job', JOB_CARD_IN: 'Back from job', ASSEMBLY_IN: 'Packed or unpacked +', ASSEMBLY_OUT: 'Packed or unpacked −',
};

export default function PartShow({ part, options, priceChanges }) {
    const [tab, setTab] = useState('Stock');
    const { confirmDelete, deleteDialog } = useDeleteRecord();

    const totalAvailable = part.stock.reduce((n, l) => n + l.qty_available, 0);
    const avgCost = part.stock.length ? part.stock[0].average_cost : 0;

    return (
        <ModuleLayout
            navConfig={navConfig}
            title={part.part_number}
            breadcrumbs={[
                { label: 'Inventory', href: route('modules.show', 'inventory') },
                { label: 'Parts', href: route('inventory.parts.index') },
                { label: part.part_number },
            ]}
        >
            <Head title={part.part_number} />

            <div className="space-y-5">
                {/* Header + summary strip */}
                <div className="bg-white rounded-xl shadow-sm border border-slate-100 p-6">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="min-w-0">
                            <div className="flex items-center gap-2.5 flex-wrap">
                                <h1 className="font-mono text-2xl font-semibold text-slate-900">{part.part_number}</h1>
                                <StatusBadge status={part.is_active ? 'active' : 'inactive'} />
                                {part.is_oem && <StatusBadge status="posted" label="OEM" />}
                                {part.is_discontinued && <StatusBadge status="expired" label="Discontinued" />}
                            </div>
                            <p className="text-slate-700 mt-1">{part.description}</p>
                            <p className="text-sm text-slate-600 mt-0.5">
                                <EntityLink type="brand" id={part.brand_id} label={part.brand} muted title="Brand" />
                                {part.category ? <> · <EntityLink type="category" id={part.category_id} label={part.category} muted title="Parts in this category" /></> : null}
                                {part.unit ? ` · per ${part.unit}` : ''}
                                {part.oem_number ? ` · OEM ${part.oem_number}` : ''}
                            </p>
                        </div>
                        <div className="flex gap-2">
                            <Link
                                href={route('inventory.labels.index', { part: part.id })}
                                title="Barcode labels for this part — one per unit on hand"
                                className="inline-flex items-center gap-2 rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            >
                                <Barcode className="w-4 h-4" />
                                Print labels
                            </Link>
                            <Link
                                href={route('inventory.parts.edit', part.id)}
                                className="inline-flex items-center gap-2 rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            >
                                <Pencil className="w-4 h-4" />
                                Edit
                            </Link>
                            <button
                                onClick={() => confirmDelete({
                                    url: route('inventory.parts.destroy', part.id),
                                    label: `part ${part.part_number}`,
                                    message: 'Parts with stock or document history are deactivated — the ledger keeps pointing at them. A never-used part is deleted outright.',
                                })}
                                className="inline-flex items-center gap-2 rounded-lg border border-red-200 px-4 py-2 text-sm font-medium text-red-600 hover:bg-red-50"
                            >
                                <Trash2 className="w-4 h-4" />
                                Delete
                            </button>
                        </div>
                    </div>

                    {part.superseded_by && (
                        <Link
                            href={route('inventory.parts.show', part.superseded_by.id)}
                            className="mt-4 flex items-center gap-2 rounded-lg bg-amber-50 border border-amber-200 px-4 py-2.5 text-sm text-amber-800 hover:bg-amber-100"
                        >
                            This part is replaced — use{' '}
                            <span className="font-mono font-bold">{part.superseded_by.part_number}</span>
                            <ArrowRight className="w-4 h-4 ml-auto" />
                        </Link>
                    )}

                    <div className="mt-4 grid grid-cols-2 sm:grid-cols-4 gap-4 border-t border-slate-100 pt-4 text-sm">
                        <div>
                            <div className="text-xs text-slate-600">Available</div>
                            <div className={`text-lg font-bold tabular-nums ${totalAvailable > 0 ? 'text-green-700' : 'text-slate-600'}`}>
                                {totalAvailable}
                            </div>
                        </div>
                        <div>
                            <div className="text-xs text-slate-600">Average cost</div>
                            <div className="text-lg font-bold tabular-nums text-slate-800">
                                <MoneyDisplay amount={avgCost} />
                            </div>
                        </div>
                        <div>
                            <div className="text-xs text-slate-600">Cars it fits</div>
                            <div className="text-lg font-bold tabular-nums text-slate-800">{part.fitments.length}</div>
                        </div>
                        <div>
                            <div className="text-xs text-slate-600">Matching numbers</div>
                            <div className="text-lg font-bold tabular-nums text-slate-800">{part.cross_references.length}</div>
                        </div>
                    </div>
                </div>

                {/* Tabs */}
                <div className="flex max-w-full flex-wrap gap-1 border-b border-slate-200">
                    {TABS.map((t) => (
                        <button
                            key={t}
                            onClick={() => setTab(t)}
                            className={`px-4 py-2 text-sm font-medium rounded-t-lg transition-colors ${
                                tab === t
                                    ? 'bg-white border border-b-white border-slate-200 text-orange-700 -mb-px'
                                    : 'text-slate-500 hover:text-slate-700'
                            }`}
                        >
                            {t}
                        </button>
                    ))}
                </div>

                {tab === 'Stock' && <StockTab part={part} />}
                {tab === 'Prices' && <PricesTab changes={priceChanges} />}
                {tab === 'Movements' && <MovementsTab part={part} />}
                {tab === 'Cars it fits' && <FitmentsTab part={part} makes={options.makes} />}
                {tab === 'Matching numbers' && <CrossRefsTab part={part} brands={options.brands} />}
                {tab === 'Replacement' && <SupersessionTab part={part} />}

                <RelatedLinks groups={relatedGroups(part)} />
            </div>
            {deleteDialog}
        </ModuleLayout>
    );
}

// Everything this part touches, with ids so each is a real link (UI-13).
function relatedGroups(part) {
    const stockItems = part.stock.flatMap((l) => [
        { type: 'stock', number: part.part_number, label: `${l.branch}: ${l.qty_available} avail` },
        ...(l.bin_id ? [{ type: 'bin', id: l.bin_id, label: `bin ${l.bin}`, mono: true }] : []),
    ]);
    const suppliers = [...part.suppliers]
        .sort((a, b) => Number(b.is_preferred) - Number(a.is_preferred))
        .map((s) => ({ type: 'supplier', id: s.id, label: `${s.is_preferred ? `${s.name} ★` : s.name}${s.supplier_part_number ? ` · ${s.supplier_part_number}` : ''}` }));
    const fitments = part.fitments
        .filter((f) => f.model_id)
        .map((f) => ({ type: 'model', id: f.model_id, label: `${f.make} ${f.model}${f.years ? ` (${f.years})` : ''}` }));
    const makeOnly = part.fitments
        .filter((f) => !f.model_id && f.make_id)
        .map((f) => ({ type: 'make', id: f.make_id, label: `${f.make} (all models)`, params: { make_id: f.make_id } }));
    const crossRefs = part.cross_references.flatMap((x) => [
        ...(x.part_id ? [{ type: 'part', id: x.part_id, label: x.part_number, mono: true }] : []),
        ...(x.brand_id ? [{ type: 'brand', id: x.brand_id, label: `${x.brand} ${x.number}` }] : []),
    ]);
    const chain = [
        ...(part.superseded_by ? [{ type: 'part', id: part.superseded_by.id, label: `→ ${part.superseded_by.part_number}`, mono: true }] : []),
        ...part.supersedes.map((s) => ({ type: 'part', id: s.id, label: `← ${s.part_number}`, mono: true })),
    ];

    return [
        { title: 'Stock per branch', items: stockItems },
        { title: 'Suppliers', items: suppliers },
        { title: 'Price lists', items: part.price_lists.map((p) => ({ type: 'price_list', id: p.id, label: `${p.name}` })) },
        { title: 'Fits these cars', items: [...fitments, ...makeOnly] },
        { title: 'Matching numbers', items: crossRefs },
        { title: 'Replacement chain', items: chain },
        { title: 'Category', items: part.category_id ? [{ type: 'category', id: part.category_id, label: part.category }] : [] },
        { title: 'Brand', items: part.brand_id ? [{ type: 'brand', id: part.brand_id, label: part.brand }] : [] },
    ];
}

/** How the typed selling price and the cost at suppliers went up and down. */
function PricesTab({ changes }) {
    const Table = ({ title, rows, type }) => (
        <section>
            <h3 className="mb-2 text-lg font-semibold text-slate-900">{title}</h3>
            {rows.length === 0 ? <p className="text-base text-slate-700">No changes yet. They are written down from now on.</p> : (
                <div className="overflow-x-auto"><FindRows><table className="w-full text-base">
                    <thead><tr className="border-b border-slate-300 text-left"><th className="py-2 pr-4">Day</th><th className="px-4 py-2">Where</th><th className="px-4 py-2 text-right">Was</th><th className="px-4 py-2 text-right">Became</th><th className="py-2 pl-4">By</th></tr></thead>
                    <tbody className="divide-y divide-slate-200">{rows.map((c) => <tr key={c.id}><td className="py-2 pr-4">{new Date(c.at).toLocaleDateString(place(), { day: 'numeric', month: 'short', year: 'numeric' })}</td>
                        <td className="px-4"><EntityLink type={type} id={c.supplier_id ?? c.list_id} label={c.where} /></td><td className="px-4 text-right">{c.old === null ? '—' : <MoneyDisplay amount={c.old} />}</td><td className="px-4 text-right font-medium">{c.new === null ? 'Taken away' : <MoneyDisplay amount={c.new} />}</td><td className="pl-4">{c.by ?? '—'}</td></tr>)}</tbody>
                </table></FindRows></div>
            )}
        </section>
    );
    return <div className="space-y-6 rounded-xl border border-slate-200 bg-white p-5"><Table title="Selling price, before VAT" rows={changes.price} type="price_list" />{changes.supplier && <Table title="Cost at suppliers" rows={changes.supplier} type="supplier" />}</div>;
}

function MovementsTab({ part }) {
    return (
        <div className="bg-white rounded-xl shadow-sm border border-slate-100 overflow-hidden">
            {part.movements.length === 0 ? (
                <p className="px-6 py-10 text-center text-sm text-slate-600">
                    No movements yet — every receipt, sale, adjustment and transfer will show here from the stock ledger.
                </p>
            ) : (
                <FindRows><table className="w-full text-sm">
                    <thead>
                        <tr className="text-left text-xs text-slate-600 border-b border-slate-100">
                            <th className="px-6 py-3">Date</th>
                            <th className="px-3 py-3">Type</th>
                            <th className="px-3 py-3">Branch</th>
                            <th className="px-3 py-3 text-right">Qty</th>
                            <th className="px-3 py-3 text-right">Unit cost</th>
                            <th className="px-3 py-3 text-right">Balance</th>
                            <th className="px-6 py-3">Reference</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-50">
                        {part.movements.map((m) => (
                            <tr key={m.id}>
                                <td className="px-6 py-2.5 tabular-nums text-slate-500 whitespace-nowrap">{m.date}</td>
                                <td className="px-3 py-2.5">
                                    <span className="text-slate-700">{MOVEMENT_TYPE_LABEL[m.type] ?? m.type}</span>
                                    {m.notes && <span className="block text-xs text-slate-600 truncate max-w-[16rem]" title={m.notes}>{m.notes}</span>}
                                </td>
                                <td className="px-3 py-2.5"><EntityLink type="branch" id={m.branch_id} label={m.branch} muted /></td>
                                <td className={`px-3 py-2.5 text-right tabular-nums font-semibold ${m.qty < 0 ? 'text-red-600' : 'text-emerald-600'}`}>
                                    {m.qty > 0 ? '+' : ''}{m.qty}
                                </td>
                                <td className="px-3 py-2.5 text-right tabular-nums"><MoneyDisplay amount={m.unit_cost} /></td>
                                <td className="px-3 py-2.5 text-right tabular-nums text-slate-500">{m.running_balance}</td>
                                <td className="px-6 py-2.5">
                                    {m.reference
                                        ? <EntityLink type={m.reference.type} id={m.reference.id} label={m.reference.label} mono />
                                        : <span className="text-slate-600">{m.reference_text ?? '—'}</span>}
                                    {m.reference_extra && (
                                        <span className="text-xs text-slate-600"> · <EntityLink type={m.reference_extra.type} id={m.reference_extra.id} label={m.reference_extra.label} mono muted /></span>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table></FindRows>
            )}
            <p className="px-6 py-2 text-xs text-slate-600 border-t border-slate-50">Last {part.movements.length} ledger entries, newest first. The ledger is append-only — nothing here can be edited.</p>
        </div>
    );
}

function StockTab({ part }) {
    return (
        <div className="bg-white rounded-xl shadow-sm border border-slate-100 overflow-hidden">
            {part.stock.length === 0 ? (
                <p className="px-6 py-10 text-center text-sm text-slate-600">
                    No stock records yet — stock appears here after the first receipt or opening balance.
                </p>
            ) : (
                <FindRows><table className="w-full text-sm">
                    <thead>
                        <tr className="text-left text-xs text-slate-600 border-b border-slate-100">
                            <th className="px-6 py-3">Branch</th>
                            <th className="px-3 py-3">Shelf</th>
                            <th className="px-3 py-3 text-right">On hand</th>
                            <th className="px-3 py-3 text-right">Reserved</th>
                            <th className="px-3 py-3 text-right">Available</th>
                            <th className="px-6 py-3 text-right">Avg cost</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-50">
                        {part.stock.map((l, i) => (
                            <tr key={l.id ?? i}>
                                <td className="px-6 py-2.5"><EntityLink type="branch" id={l.branch_id} label={l.branch} className="font-medium" /></td>
                                <td className="px-3 py-2.5"><EntityLink type="bin" id={l.bin_id} label={l.bin ?? '—'} mono muted /></td>
                                <td className="px-3 py-2.5 text-right tabular-nums">{l.qty_on_hand}</td>
                                <td className="px-3 py-2.5 text-right tabular-nums text-slate-600">{l.qty_reserved}</td>
                                <td className="px-3 py-2.5 text-right tabular-nums font-semibold text-green-700">{l.qty_available}</td>
                                <td className="px-6 py-2.5 text-right tabular-nums"><MoneyDisplay amount={l.average_cost} /></td>
                            </tr>
                        ))}
                    </tbody>
                </table></FindRows>
            )}
        </div>
    );
}

function FitmentsTab({ part, makes }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        make_id: '', year_from: '', year_to: '', engine_code: '', notes: '',
    });
    const input = 'w-full rounded-lg border border-slate-300 px-3 py-2 text-sm';

    return (
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
            <div className="lg:col-span-2 bg-white rounded-xl shadow-sm border border-slate-100 overflow-hidden">
                {part.fitments.length === 0 ? (
                    <p className="px-6 py-10 text-center text-sm text-slate-600">No cars yet. Add the cars this part fits.</p>
                ) : (
                    <FindRows><table className="w-full text-sm">
                        <tbody className="divide-y divide-slate-50">
                            {part.fitments.map((f) => (
                                <tr key={f.id}>
                                    <td className="px-6 py-2.5">
                                        <EntityLink type="make" id={f.make_id} label={f.make} params={f.make_id ? { make_id: f.make_id } : undefined} className="font-medium" title="Models of this make" />
                                        {f.model && <> <EntityLink type="model" id={f.model_id} label={f.model} className="text-slate-600" /></>}
                                        {f.variant && <span className="text-slate-600"> · {f.variant}</span>}
                                    </td>
                                    <td className="px-3 py-2.5 tabular-nums text-slate-500">{f.years ?? 'all years'}</td>
                                    <td className="px-3 py-2.5"><EntityLink type="engine" number={f.engine_code} label={f.engine_code} mono muted /></td>
                                    <td className="px-6 py-2.5 text-right">
                                        <button
                                            onClick={() => router.delete(route('inventory.parts.fitments.destroy', [part.id, f.id]), { preserveScroll: true })}
                                            aria-label="Remove this car"
                                            className="p-1.5 rounded text-slate-500 hover:text-red-600 hover:bg-red-50"
                                        >
                                            <Trash2 className="w-4 h-4" />
                                        </button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table></FindRows>
                )}
            </div>

            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    post(route('inventory.parts.fitments.store', part.id), { preserveScroll: true, onSuccess: () => reset() });
                }}
                className="bg-white rounded-xl shadow-sm border border-slate-100 p-5 space-y-3"
            >
                <h2 className="text-base font-semibold text-slate-900">Add a car</h2>
                <FormField label="Make" htmlFor="fit-make" required error={errors.make_id}>
                    <Select id="fit-make" value={data.make_id} onChange={(e) => setData('make_id', e.target.value)} className={input}>
                        <option value="">Select make…</option>
                        {makes.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
                    </Select>
                </FormField>
                <div className="grid grid-cols-2 gap-3">
                    <FormField label="Year from" htmlFor="fit-yf" error={errors.year_from}>
                        <input id="fit-yf" type="number" value={data.year_from} onChange={(e) => setData('year_from', e.target.value)} className={input} />
                    </FormField>
                    <FormField label="Year to" htmlFor="fit-yt" error={errors.year_to}>
                        <input id="fit-yt" type="number" value={data.year_to} onChange={(e) => setData('year_to', e.target.value)} className={input} />
                    </FormField>
                </div>
                <FormField label="Engine code" htmlFor="fit-engine" error={errors.engine_code}>
                    <input id="fit-engine" value={data.engine_code} onChange={(e) => setData('engine_code', e.target.value.toUpperCase())} className={`${input} font-mono`} />
                </FormField>
                <p className="text-xs text-slate-600">
                    Fine-grained models can be added after saving — make-level covers all models.
                </p>
                <button
                    type="submit"
                    disabled={processing || !data.make_id}
                    className="w-full inline-flex items-center justify-center gap-2 rounded-lg bg-orange-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-orange-800 disabled:opacity-40"
                >
                    <Plus className="w-4 h-4" />
                    Add a car
                </button>
            </form>
        </div>
    );
}

function CrossRefsTab({ part, brands }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        reference_number: '', brand_id: '', type: 'aftermarket',
    });
    const input = 'w-full rounded-lg border border-slate-300 px-3 py-2 text-sm';

    return (
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
            <div className="lg:col-span-2 bg-white rounded-xl shadow-sm border border-slate-100 overflow-hidden">
                {part.cross_references.length === 0 ? (
                    <p className="px-6 py-10 text-center text-sm text-slate-600">No matching numbers — add the other numbers this part is known by.</p>
                ) : (
                    <FindRows><table className="w-full text-sm">
                        <tbody className="divide-y divide-slate-50">
                            {part.cross_references.map((x) => (
                                <tr key={x.id}>
                                    <td className="px-6 py-2.5">
                                        {x.part_id
                                            ? <EntityLink type="part" id={x.part_id} label={x.number} mono className="font-semibold" title={`Catalogue part ${x.part_number}`} />
                                            : <span className="font-mono font-semibold text-slate-800">{x.number}</span>}
                                    </td>
                                    <td className="px-3 py-2.5"><EntityLink type="brand" id={x.brand_id} label={x.brand ?? '—'} muted /></td>
                                    <td className="px-3 py-2.5"><StatusBadge status={x.type === 'oem' ? 'posted' : 'draft'} label={x.type} /></td>
                                    <td className="px-6 py-2.5 text-right">
                                        <button
                                            onClick={() => router.delete(route('inventory.parts.crossrefs.destroy', [part.id, x.id]), { preserveScroll: true })}
                                            aria-label="Remove matching number"
                                            className="p-1.5 rounded text-slate-500 hover:text-red-600 hover:bg-red-50"
                                        >
                                            <Trash2 className="w-4 h-4" />
                                        </button>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table></FindRows>
                )}
            </div>

            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    post(route('inventory.parts.crossrefs.store', part.id), { preserveScroll: true, onSuccess: () => reset() });
                }}
                className="bg-white rounded-xl shadow-sm border border-slate-100 p-5 space-y-3"
            >
                <h2 className="text-base font-semibold text-slate-900">Add a matching number</h2>
                <FormField label="Reference number" htmlFor="xr-number" required error={errors.reference_number}>
                    <input id="xr-number" value={data.reference_number} onChange={(e) => setData('reference_number', e.target.value)} className={`${input} font-mono`} />
                </FormField>
                <FormField label="Brand" htmlFor="xr-brand" error={errors.brand_id}>
                    <Select id="xr-brand" value={data.brand_id} onChange={(e) => setData('brand_id', e.target.value)} className={input}>
                        <option value="">—</option>
                        {brands.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                    </Select>
                </FormField>
                <FormField label="Type" htmlFor="xr-type" required error={errors.type}>
                    <Select id="xr-type" value={data.type} onChange={(e) => setData('type', e.target.value)} className={input}>
                        <option value="oem">OEM number</option>
                        <option value="aftermarket">Aftermarket equivalent</option>
                        <option value="competitor">Competitor code</option>
                        <option value="ean">Barcode</option>
                    </Select>
                </FormField>
                <button
                    type="submit"
                    disabled={processing || !data.reference_number}
                    className="w-full inline-flex items-center justify-center gap-2 rounded-lg bg-orange-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-orange-800 disabled:opacity-40"
                >
                    <Plus className="w-4 h-4" />
                    Add Reference
                </button>
            </form>
        </div>
    );
}

function SupersessionTab({ part }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        new_part_number: '', reason: '',
    });
    const input = 'w-full rounded-lg border border-slate-300 px-3 py-2 text-sm';

    return (
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
            <div className="lg:col-span-2 bg-white rounded-xl shadow-sm border border-slate-100 p-6 space-y-3 text-sm">
                {part.superseded_by ? (
                    <p className="text-slate-700">
                        <span className="font-mono font-semibold">{part.part_number}</span> is replaced by{' '}
                        <Link href={route('inventory.parts.show', part.superseded_by.id)} className="font-mono font-semibold text-orange-700 hover:underline">
                            {part.superseded_by.part_number}
                        </Link>
                        . Searches for the old number automatically point staff to the replacement.
                    </p>
                ) : (
                    <p className="text-slate-500">This part is not replaced.</p>
                )}
                {part.supersedes.length > 0 && (
                    <p className="text-slate-700">
                        It replaces:{' '}
                        {part.supersedes.map((s, i) => (
                            <span key={s.id}>
                                {i > 0 && ', '}
                                <Link href={route('inventory.parts.show', s.id)} className="font-mono text-orange-700 hover:underline">
                                    {s.part_number}
                                </Link>
                            </span>
                        ))}
                    </p>
                )}
            </div>

            {!part.superseded_by && (
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        post(route('inventory.parts.supersession.store', part.id), { preserveScroll: true, onSuccess: () => reset() });
                    }}
                    className="bg-white rounded-xl shadow-sm border border-slate-100 p-5 space-y-3"
                >
                    <h2 className="text-base font-semibold text-slate-900">Replaced by another part</h2>
                    <FormField label="Replaced by (part number)" htmlFor="ss-new" required error={errors.new_part_number} help="This part becomes discontinued; searches redirect to the new number.">
                        <input id="ss-new" value={data.new_part_number} onChange={(e) => setData('new_part_number', e.target.value.toUpperCase())} className={`${input} font-mono`} />
                    </FormField>
                    <FormField label="Reason" htmlFor="ss-reason" error={errors.reason}>
                        <input id="ss-reason" value={data.reason} onChange={(e) => setData('reason', e.target.value)} className={input} />
                    </FormField>
                    <button
                        type="submit"
                        disabled={processing || !data.new_part_number}
                        className="w-full rounded-lg bg-orange-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-orange-800 disabled:opacity-40"
                    >
                        Save
                    </button>
                </form>
            )}
        </div>
    );
}
