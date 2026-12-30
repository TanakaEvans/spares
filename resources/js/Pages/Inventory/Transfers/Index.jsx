import { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/inventory';
import DataTable from '@/Components/DataTable';
import EntityLink from '@/Components/EntityLink';
import FormField from '@/Components/FormField';
import ListToolbar from '@/Components/ListToolbar';
import PartLinePicker from '@/Components/PartLinePicker';
import StatusBadge from '@/Components/StatusBadge';
import Select from '@/Components/Select';
import { useListFilter } from '@/lib/listFilters';

const STATUS_PILLS = [
    { key: '', label: 'All' },
    { key: 'draft', label: 'Not sent yet' },
    { key: 'dispatched', label: 'On the way' },
    { key: 'received', label: 'Received' },
    { key: 'cancelled', label: 'Cancelled' },
];

export default function TransfersIndex({ transfers, branches, toBranches = branches, sisters, filters = {} }) {
    const { data, setData, post, transform, processing, errors, reset } = useForm({
        from_branch_id: branches[0]?.id ?? '',
        to_branch_id: toBranches.find((b) => b.id !== branches[0]?.id)?.id ?? '',
        notes: '', lines: [],
    });
    const [lines, setLines] = useState([]);
    const sister = sisters?.[data.from_branch_id]?.[data.to_branch_id]; // the name of another company of ours
    const filter = useListFilter('inventory.transfers.index', filters);
    const input = 'w-full rounded-lg border border-slate-300 px-3 py-2 text-sm';

    function sync(next) {
        setLines(next);
        setData('lines', next.map(({ part_id, qty }) => ({ part_id, qty })));
    }

    function save(sendNow) {
        transform((d) => ({ ...d, send_now: sendNow }));
        post(route('inventory.transfers.store'), { preserveScroll: true, onSuccess: () => { reset(); setLines([]); } });
    }

    return (
        <ModuleLayout
            navConfig={navConfig}
            title="Move between branches"
            breadcrumbs={[
                { label: 'Inventory', href: route('modules.show', 'inventory') },
                { label: 'Move between branches' },
            ]}
        >
            <Head title="Move between branches" />

            <ListToolbar
                filters={filters}
                onFilter={filter}
                searchPlaceholder="Transfer number or branch…"
                searchClass="w-64"
                dateRange
                exportRoute="inventory.transfers.export"
            >
                <div className="flex max-w-full flex-wrap items-center gap-1 rounded-lg border border-slate-200 bg-white p-1" role="tablist" aria-label="Status filter">
                    {STATUS_PILLS.map((s) => (
                        <button key={s.key} role="tab" aria-selected={(filters.status ?? '') === s.key} onClick={() => filter({ status: s.key })}
                            className={`rounded-md px-3 py-1.5 text-sm font-medium transition ${(filters.status ?? '') === s.key ? 'bg-orange-700 text-white' : 'text-slate-600 hover:bg-slate-100'}`}>
                            {s.label}
                        </button>
                    ))}
                </div>
            </ListToolbar>

            <div className="grid grid-cols-1 xl:grid-cols-3 gap-6 items-start mt-4">
                <div className="xl:col-span-2">
                    <DataTable
                        columns={[
                            { key: 'transfer_number', label: 'Number', sortable: 'transfer_number', render: (t) => <EntityLink type="transfer" id={t.id} label={t.transfer_number} mono className="font-semibold" /> },
                            { key: 'from', label: 'From', render: (t) => <EntityLink type="branch" id={t.from_branch_id} label={t.from} muted /> },
                            { key: 'to', label: 'To', render: (t) => <EntityLink type="branch" id={t.to_branch_id} label={t.to} muted /> },
                            {
                                key: 'lines', label: 'Lines',
                                render: (t) => (
                                    <span className="text-xs text-slate-600">
                                        {t.lines.map((l, i) => (
                                            <span key={l.part_id ?? i}>
                                                {i > 0 && ', '}
                                                <EntityLink type="part" id={l.part_id} label={l.part_number} mono muted /> ×{l.qty}
                                            </span>
                                        ))}
                                    </span>
                                ),
                            },
                            { key: 'status', label: 'Status', sortable: 'status', render: (t) => <StatusBadge status={t.status} /> },
                            {
                                key: 'actions', label: '',
                                render: (t) => (
                                    <div onClick={(e) => e.stopPropagation()}>
                                        {t.status === 'draft' && (
                                            <button
                                                onClick={() => router.post(route('inventory.transfers.dispatch', t.id), {}, { preserveScroll: true })}
                                                className="text-xs font-semibold text-orange-700 hover:underline"
                                            >
                                                Send
                                            </button>
                                        )}
                                        {t.status === 'dispatched' && (
                                            <button
                                                onClick={() => router.post(route('inventory.transfers.receive', t.id), {}, { preserveScroll: true })}
                                                className="text-xs font-semibold text-green-700 hover:underline"
                                            >
                                                Receive
                                            </button>
                                        )}
                                    </div>
                                ),
                            },
                        ]}
                        rows={transfers.data}
                        pagination={transfers}
                        sorting={{ filters, onFilter: filter }}
                        rowHref={(t) => route('inventory.transfers.show', t.id)}
                        emptyTitle="No stock moves yet"
                        emptyMessage="Send stock to another branch. They press Receive when it arrives."
                    />
                </div>

                <form
                    onSubmit={(e) => { e.preventDefault(); save(true); }}
                    className="bg-white rounded-xl shadow-sm border border-slate-100 p-5 space-y-3"
                >
                    <h2 className="text-base font-semibold text-slate-900">New stock move</h2>
                    <div className="grid grid-cols-2 gap-3">
                        <FormField label="From branch" htmlFor="tr-from" required error={errors.from_branch_id}>
                            <Select id="tr-from" value={data.from_branch_id} onChange={(e) => setData('from_branch_id', e.target.value)} className={input}>
                                {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                            </Select>
                        </FormField>
                        <FormField label="To branch" htmlFor="tr-to" required error={errors.to_branch_id}>
                            <Select id="tr-to" value={data.to_branch_id} onChange={(e) => setData('to_branch_id', e.target.value)} className={input}>
                                {toBranches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                            </Select>
                        </FormField>
                    </div>
                    {sister && <p role="status" className="rounded-lg border border-sky-200 bg-sky-50 px-3 py-2.5 text-base text-sky-900">This branch belongs to {sister}. Sending makes an invoice to them, and receiving puts it with what they owe.</p>}
                    <PartLinePicker onPick={(p) => {
                        if (lines.some((l) => l.part_id === p.id)) return;
                        sync([...lines, { part_id: p.id, part_number: p.part_number, qty: 1 }]);
                    }} />
                    {errors.lines && <p className="text-xs text-red-600">{errors.lines}</p>}
                    {errors.to_branch_id && <p className="text-xs text-red-600">{errors.to_branch_id}</p>}

                    {lines.map((l, i) => (
                        <div key={l.part_id} className="flex items-center gap-2 text-sm">
                            <span className="font-mono font-semibold text-slate-800 flex-1 truncate">{l.part_number}</span>
                            <input
                                type="number" step="0.01" min="0.01" value={l.qty}
                                aria-label={`Quantity for ${l.part_number}`}
                                onChange={(e) => sync(lines.map((x, idx) => idx === i ? { ...x, qty: Number(e.target.value) || 0 } : x))}
                                className="w-24 rounded-lg border border-slate-300 px-2 py-1.5 text-right tabular-nums"
                            />
                            <button type="button" onClick={() => sync(lines.filter((_, idx) => idx !== i))} aria-label="Remove line" className="p-1 rounded text-slate-500 hover:text-red-600">
                                <Trash2 className="w-4 h-4" />
                            </button>
                        </div>
                    ))}

                    <button
                        type="submit"
                        disabled={processing || lines.length === 0 || data.from_branch_id === data.to_branch_id}
                        title={data.from_branch_id === data.to_branch_id ? 'Branches must differ' : lines.length === 0 ? 'Add at least one line' : undefined}
                        className="w-full rounded-lg bg-orange-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-orange-800 disabled:opacity-40 disabled:cursor-not-allowed"
                    >
                        {processing ? 'Saving…' : 'Send now'}
                    </button>
                    <button type="button" onClick={() => save(false)} disabled={processing || lines.length === 0 || data.from_branch_id === data.to_branch_id}
                        className="w-full rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-40">
                        Save, send later
                    </button>
                </form>
            </div>
        </ModuleLayout>
    );
}
