import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { CheckCircle2, ClipboardCheck } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/inventory';
import EntityLink from '@/Components/EntityLink';
import MoneyDisplay from '@/Components/MoneyDisplay';
import RelatedLinks from '@/Components/RelatedLinks';
import StatusBadge from '@/Components/StatusBadge';
import ConfirmDialog from '@/Components/ConfirmDialog';
import FindRows from '@/Components/FindRows';

function CountInput({ take, line }) {
    const [value, setValue] = useState(line.counted_qty ?? '');
    const [saving, setSaving] = useState(false);

    function save() {
        if (value === '' || Number(value) === Number(line.counted_qty)) return;
        setSaving(true);
        router.patch(route('inventory.stock-takes.count', [take.id, line.id]), { counted_qty: value }, {
            preserveScroll: true, preserveState: true, onFinish: () => setSaving(false),
        });
    }

    return (
        <input
            type="number" step="0.01" min="0" value={value}
            aria-label={`Counted qty for ${line.part_number}`}
            onChange={(e) => setValue(e.target.value)}
            onBlur={save}
            onKeyDown={(e) => e.key === 'Enter' && e.currentTarget.blur()}
            className={`w-24 rounded border px-2 py-1 text-right tabular-nums ${saving ? 'border-orange-300 bg-orange-50' : 'border-slate-300'}`}
        />
    );
}

export default function StockTakeShow({ take, recountValue, phone }) {
    const [postOpen, setPostOpen] = useState(false);
    const [processing, setProcessing] = useState(false);
    const counting = take.status === 'counting';
    const review = take.status === 'review';

    const countedLines = take.lines.filter((l) => l.counted_qty !== null);
    const varianceLines = countedLines.filter((l) => Math.abs(l.variance) > 0.001);
    const netValue = varianceLines.reduce((n, l) => n + l.variance_value, 0);

    function act(routeName, opts = {}) {
        setProcessing(true);
        router.post(route(routeName, take.id), {}, { ...opts, onFinish: () => { setProcessing(false); setPostOpen(false); } });
    }

    return (
        <ModuleLayout
            navConfig={navConfig}
            title={take.take_number}
            breadcrumbs={[
                { label: 'Inventory', href: route('modules.show', 'inventory') },
                { label: 'Stock counts', href: route('inventory.stock-takes.index') },
                { label: take.take_number },
            ]}
        >
            <Head title={take.take_number} />

            <div className="max-w-4xl space-y-5">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <div className="flex items-center gap-3">
                            <h1 className="text-xl font-semibold text-slate-900">{take.take_number}</h1>
                            <StatusBadge status={take.status} />
                        </div>
                        <p className="mt-1 text-sm text-slate-500">
                            <span className="capitalize">{take.type} count</span> · <EntityLink type="branch" id={take.branch_id} label={take.branch} />
                            {take.started_by && <> · started by <EntityLink type="user" id={take.started_by_id} label={take.started_by} /></>}
                            {' '}· {take.lines.length} lines · {countedLines.length} counted
                        </p>
                    </div>
                    <div className="flex gap-2">
                        {counting && (
                            <button onClick={() => act('inventory.stock-takes.review', { preserveScroll: true })} disabled={processing}
                                className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-40">
                                Lock &amp; review
                            </button>
                        )}
                        {(review || counting) && (
                            <button onClick={() => setPostOpen(true)} disabled={processing}
                                className="inline-flex items-center gap-2 rounded-lg bg-orange-700 px-5 py-2.5 text-sm font-medium text-white hover:bg-orange-800 disabled:opacity-40">
                                <ClipboardCheck className="w-4 h-4" />
                                Save the count
                            </button>
                        )}
                        {take.status === 'posted' && take.adjustment_id && (
                            <Link href={route('inventory.adjustments.show', take.adjustment_id)} className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
                                <CheckCircle2 className="w-4 h-4 text-emerald-500" />
                                View {take.adjustment_number ?? 'adjustment'}
                            </Link>
                        )}
                    </div>
                </div>

                {(review || take.status === 'posted') && varianceLines.length > 0 && (
                    <div className="rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600">
                        {varianceLines.length} line{varianceLines.length > 1 ? 's' : ''} with variance · net stock value change{' '}
                        <span className={netValue < 0 ? 'text-red-600 font-semibold' : 'text-emerald-600 font-semibold'}>
                            <MoneyDisplay amount={netValue} />
                        </span>
                    </div>
                )}

                {phone && (
                    <div className="flex flex-wrap items-center gap-4 rounded-xl border border-slate-300 bg-white p-4 text-base text-slate-900">
                        <img src={phone.code} alt="Code that opens this count on a phone" className="h-28 w-28" />
                        <div className="min-w-0 flex-1"><b className="font-semibold">Count with a phone</b><p>Point the camera of the phone at this code and log in. More than one person can count at the same time.</p>
                            <Link href={route('inventory.phone.count', take.id)} className="text-orange-800 underline">Open it here</Link></div>
                        <button type="button" onClick={() => router.reload({ only: ['take'] })} className="min-h-11 rounded-lg border border-slate-400 bg-white px-4 font-medium">Show what is new</button>
                    </div>
                )}

                <div className="rounded-xl border border-slate-100 bg-white overflow-hidden">
                    <FindRows><table className="w-full text-sm">
                        <thead>
                            <tr className="text-left text-xs text-slate-600 border-b border-slate-100">
                                <th className="px-4 py-2.5">Part</th>
                                <th className="px-2 py-2.5 text-right">System</th>
                                <th className="px-2 py-2.5 text-right">Counted</th>
                                <th className="px-2 py-2.5 text-right">Difference</th>
                                <th className="px-4 py-2.5 text-right">Value</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-50">
                            {take.lines.map((l) => {
                                const bigVariance = l.variance_value !== null && Math.abs(l.variance_value) >= recountValue;
                                return (
                                    <tr key={l.id} className={bigVariance ? 'bg-amber-50' : ''}>
                                        <td className="px-4 py-2.5">
                                            <EntityLink type="part" id={l.part_id} label={l.part_number} mono className="font-semibold" />
                                            <span className="block text-xs text-slate-600 truncate max-w-[18rem]">{l.description}</span>
                                            {l.kept_for_jobs > 0 && <span className="block text-sm text-slate-800">{l.kept_for_jobs} of these are kept aside for jobs. Count them too.</span>}
                                            {l.counts.length > 0 && l.counts.some((c) => c.shelf) && <span className="block text-sm text-slate-800">{l.counts.map((c) => `${c.shelf ?? 'No shelf'}: ${c.qty}${c.by ? ` (${c.by})` : ''}`).join(', ')}</span>}
                                            {l.moved && <span className="block text-sm font-medium text-amber-900">Moved while it was being counted. Count it again.</span>}
                                            {l.gone_to_jobs > 0 && <span className="block text-sm font-medium text-amber-900">{l.gone_to_jobs} went to jobs after this count began. Counted after that? Add {l.gone_to_jobs} to your number.</span>}
                                            {bigVariance && <span className="text-xs text-amber-600">Big difference. Count again.</span>}
                                        </td>
                                        <td className="px-2 py-2.5 text-right tabular-nums text-slate-600">{l.system_qty}</td>
                                        <td className="px-2 py-2.5 text-right">
                                            {counting ? <CountInput take={take} line={l} />
                                                : <span className="tabular-nums text-slate-700">{l.counted_qty ?? '—'}</span>}
                                        </td>
                                        <td className="px-2 py-2.5 text-right tabular-nums">
                                            {l.variance === null ? <span className="text-slate-500">—</span>
                                                : <span className={l.variance < 0 ? 'text-red-600' : l.variance > 0 ? 'text-emerald-600' : 'text-slate-600'}>{l.variance > 0 ? '+' : ''}{l.variance}</span>}
                                        </td>
                                        <td className="px-4 py-2.5 text-right tabular-nums text-slate-500">
                                            {l.variance_value === null ? '—' : <MoneyDisplay amount={l.variance_value} />}
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table></FindRows>
                </div>

                <RelatedLinks
                    trace={[
                        { type: 'stock_take', id: take.id, label: take.take_number, current: true },
                        take.adjustment_id
                            ? { type: 'adjustment', id: take.adjustment_id, label: take.adjustment_number ?? 'Correction' }
                            : { label: 'Correction (on post)', pending: true },
                        take.journal_id
                            ? { type: 'journal', id: take.journal_id, label: 'Journal' }
                            : { label: 'Journal', pending: true },
                    ]}
                    groups={[
                        { title: 'Branch', items: [{ type: 'branch', id: take.branch_id, label: take.branch }] },
                        { title: 'Started by', items: take.started_by ? [{ type: 'user', id: take.started_by_id, label: take.started_by }] : [] },
                        { title: 'Parts counted', items: take.lines.slice(0, 40).map((l) => ({ type: 'part', id: l.part_id, label: l.part_number, mono: true })) },
                    ]}
                />
            </div>

            <ConfirmDialog
                open={postOpen}
                title={`Post ${take.take_number}?`}
                message={varianceLines.length === 0
                    ? 'No variances found — the take will close with no stock movement.'
                    : `${varianceLines.length} difference${varianceLines.length > 1 ? 's' : ''} will be corrected in stock. This cannot be undone.`}
                confirmLabel="Save the count"
                processing={processing}
                onConfirm={() => act('inventory.stock-takes.post')}
                onCancel={() => setPostOpen(false)}
            />
        </ModuleLayout>
    );
}
