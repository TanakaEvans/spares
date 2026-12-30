import { useState } from 'react';
import { Head, useForm } from '@inertiajs/react';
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
import { STOCK_REASONS, stockReason } from '@/lib/stockReasons';

export default function AdjustmentsIndex({ adjustments, branches, filters = {} }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        branch_id: branches[0]?.id ?? '', reason_code: 'correction', notes: '', lines: [],
    });
    const [lines, setLines] = useState([]);
    const filter = useListFilter('inventory.adjustments.index', filters);
    const input = 'w-full rounded-lg border border-slate-300 px-3 py-2 text-sm';
    const selectCls = 'rounded-lg border border-slate-300 px-3 py-2 text-sm';

    function sync(next) {
        setLines(next);
        setData('lines', next.map(({ part_id, direction, qty, unit_cost }) => ({ part_id, direction, qty, unit_cost })));
    }

    const opening = data.reason_code === 'opening';

    function chooseReason(reason) {
        const next = reason === 'opening' ? lines.map((l) => ({ ...l, direction: 'in' })) : lines;
        setLines(next);
        setData((d) => ({ ...d, reason_code: reason, lines: next.map(({ part_id, direction, qty, unit_cost }) => ({ part_id, direction, qty, unit_cost })) }));
    }

    return (
        <ModuleLayout
            navConfig={navConfig}
            title="Correct a quantity"
            breadcrumbs={[
                { label: 'Inventory', href: route('modules.show', 'inventory') },
                { label: 'Correction' },
            ]}
        >
            <Head title="Correct a quantity" />

            <ListToolbar
                filters={filters}
                onFilter={filter}
                searchPlaceholder="Number, reason or notes…"
                searchClass="w-64"
                dateRange
                exportRoute="inventory.adjustments.export"
            >
                <Select aria-label="Filter by reason" value={filters.reason ?? ''} onChange={(e) => filter({ reason: e.target.value })} className={selectCls}>
                    <option value="">All reasons</option>
                    {Object.entries(STOCK_REASONS).map(([r, words]) => <option key={r} value={r}>{words}</option>)}
                </Select>
                <Select aria-label="Filter by status" value={filters.status ?? ''} onChange={(e) => filter({ status: e.target.value })} className={selectCls}>
                    <option value="">All statuses</option>
                    <option value="draft">Saved for later</option>
                    <option value="posted">Done</option>
                </Select>
            </ListToolbar>

            <div className="grid grid-cols-1 xl:grid-cols-3 gap-6 items-start mt-4">
                <div className="xl:col-span-2">
                    <DataTable
                        columns={[
                            { key: 'adjustment_number', label: 'Number', sortable: 'adjustment_number', render: (a) => <EntityLink type="adjustment" id={a.id} label={a.adjustment_number} mono className="font-semibold" /> },
                            { key: 'branch', label: 'Branch', render: (a) => <EntityLink type="branch" id={a.branch_id} label={a.branch} muted /> },
                            { key: 'reason_code', label: 'Reason', sortable: 'reason_code', render: (a) => <span className="capitalize text-slate-500">{stockReason(a.reason_code)}</span> },
                            {
                                key: 'lines', label: 'Lines',
                                render: (a) => (
                                    <span className="text-xs text-slate-600">
                                        {a.lines.map((l, i) => (
                                            <span key={l.part_id ?? i}>
                                                {i > 0 && ', '}
                                                <EntityLink type="part" id={l.part_id} label={l.part_number} mono muted /> {l.direction} {l.qty}
                                            </span>
                                        ))}
                                    </span>
                                ),
                            },
                            { key: 'status', label: 'Status', sortable: 'status', render: (a) => <StatusBadge status={a.status} /> },
                        ]}
                        rows={adjustments.data}
                        pagination={adjustments}
                        sorting={{ filters, onFilter: filter }}
                        rowHref={(a) => route('inventory.adjustments.show', a.id)}
                        emptyTitle="No corrections yet"
                        emptyMessage="Use this when stock is broken, lost, found or counted wrong."
                    />
                </div>

                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        post(route('inventory.adjustments.store'), { preserveScroll: true, onSuccess: () => { reset(); setLines([]); } });
                    }}
                    className="bg-white rounded-xl shadow-sm border border-slate-100 p-5 space-y-3"
                >
                    <h2 className="text-base font-semibold text-slate-900">New correction</h2>
                    <div className="grid grid-cols-2 gap-3">
                        <FormField label="Branch" htmlFor="adj-branch" required error={errors.branch_id}>
                            <Select id="adj-branch" value={data.branch_id} onChange={(e) => setData('branch_id', e.target.value)} className={input}>
                                {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                            </Select>
                        </FormField>
                        <FormField label="Reason" htmlFor="adj-reason" required error={errors.reason_code}>
                            <Select id="adj-reason" value={data.reason_code} onChange={(e) => chooseReason(e.target.value)} className={input}>
                                {Object.entries(STOCK_REASONS).map(([r, words]) => <option key={r} value={r}>{words}</option>)}
                            </Select>
                        </FormField>
                    </div>
                    <p className="text-sm text-slate-600">
                        {opening
                            ? 'For stock that was on your shelves before you started with SparesPro. It counts as what you own, not as profit.'
                            : <>Adding stock you had before you started with SparesPro? Choose <strong>opening stock</strong>. For any other reason, what you add counts as a gain.</>}
                    </p>
                    <PartLinePicker onPick={(p) => {
                        if (lines.some((l) => l.part_id === p.id)) return;
                        sync([...lines, { part_id: p.id, part_number: p.part_number, direction: opening ? 'in' : 'out', qty: 1, unit_cost: p.suggested_cost }]);
                    }} />
                    {errors.lines && <p className="text-xs text-red-600">{errors.lines}</p>}

                    {lines.map((l, i) => (
                        <div key={l.part_id} className="flex flex-wrap items-center gap-2 text-sm">
                            <span className="font-mono font-semibold text-slate-800 w-full truncate">{l.part_number}</span>
                            <Select
                                value={l.direction}
                                disabled={opening}
                                title={opening ? 'Stock you already had can only be put in' : undefined}
                                aria-label={`Direction for ${l.part_number}`}
                                onChange={(e) => sync(lines.map((x, idx) => idx === i ? { ...x, direction: e.target.value } : x))}
                                className="w-24 shrink-0 rounded-lg border border-slate-300 px-2 py-1.5"
                            >
                                <option value="out">OUT −</option>
                                <option value="in">IN +</option>
                            </Select>
                            <input
                                type="number" step="0.01" min="0.01" value={l.qty}
                                aria-label={`Quantity for ${l.part_number}`}
                                onChange={(e) => sync(lines.map((x, idx) => idx === i ? { ...x, qty: Number(e.target.value) || 0 } : x))}
                                className="w-20 rounded-lg border border-slate-300 px-2 py-1.5 text-right tabular-nums"
                            />
                            {l.direction === 'in' && (
                                <input
                                    type="number" step="0.0001" min="0" value={l.unit_cost}
                                    aria-label={`Unit cost for ${l.part_number}`}
                                    title="Unit cost (required for IN)"
                                    onChange={(e) => sync(lines.map((x, idx) => idx === i ? { ...x, unit_cost: Number(e.target.value) || 0 } : x))}
                                    className="w-24 rounded-lg border border-slate-300 px-2 py-1.5 text-right tabular-nums"
                                />
                            )}
                            <button type="button" onClick={() => sync(lines.filter((_, idx) => idx !== i))} aria-label="Remove line" className="p-1 rounded text-slate-500 hover:text-red-600">
                                <Trash2 className="w-4 h-4" />
                            </button>
                        </div>
                    ))}

                    <button
                        type="submit"
                        disabled={processing || lines.length === 0}
                        title={lines.length === 0 ? 'Add at least one line' : undefined}
                        className="w-full rounded-lg bg-orange-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-orange-800 disabled:opacity-40 disabled:cursor-not-allowed"
                    >
                        {processing ? 'Saving…' : 'Save correction'}
                    </button>
                    <p className="text-xs text-slate-600">
                        The quantity changes as soon as you save.
                    </p>
                </form>
            </div>
        </ModuleLayout>
    );
}
