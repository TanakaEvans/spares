import { useMemo, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { RefreshCw, ShoppingCart } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/purchasing';
import EmptyState from '@/Components/EmptyState';
import EntityLink from '@/Components/EntityLink';
import Select from '@/Components/Select';
import FindRows from '@/Components/FindRows';

// The buyer's morning screen (Module 1.5): what needs ordering, and
// one click drafts the POs to each part's preferred supplier.
export default function ReorderIndex({ rows, forCustomers = [], forJobs = [], forRequests = [], branches, suppliers, suppliedBy, filters }) {
    const [selected, setSelected] = useState(() => new Set(rows.filter((r) => !r.enough).map((r) => r.part_id)));
    const [qtys, setQtys] = useState(() => Object.fromEntries(rows.map((r) => [r.part_id, r.suggested_qty])));

    const branchId = filters.branch_id ?? branches[0]?.id;

    const chosen = useMemo(
        () => rows.filter((r) => selected.has(r.part_id)),
        [rows, selected]
    );
    const [skipped, setSkipped] = useState([]);
    const [costs, setCosts] = useState({}); // what the supplier asks, for parts we never bought
    const { errors } = usePage().props;
    const [skippedJobs, setSkippedJobs] = useState([]);
    // What staff asked for: the buyer may order less, and from another supplier.
    const [requests, setRequests] = useState(() => Object.fromEntries(forRequests.map((r) => [r.requisition_line_id, { on: r.in_use, qty: r.suggested_qty, supplier: r.preferred_supplier_id ?? '' }])));
    const setRequest = (id, change) => setRequests((all) => ({ ...all, [id]: { ...all[id], ...change } }));
    const staff = forRequests.map((r) => ({ ...r, ...requests[r.requisition_line_id] })).filter((r) => r.on).map((r) => ({ ...r, suggested_qty: Number(r.qty), preferred_supplier_id: Number(r.supplier) || null }));
    const tooMany = staff.filter((r) => !(r.suggested_qty > 0) || r.suggested_qty > forRequests.find((x) => x.requisition_line_id === r.requisition_line_id).suggested_qty);
    const asked = [...staff, ...forJobs.filter((r) => !skippedJobs.includes(r.job_part_id)), ...forCustomers.filter((r) => !skipped.includes(r.customer_line_id))];
    const total = chosen.length + asked.length;
    const missingSupplier = [...asked, ...chosen].filter((r) => !r.preferred_supplier_id);
    const missingCost = [...asked, ...chosen].filter((r) => r.needs_cost && !(Number(costs[r.part_id]) > 0));
    const costOf = (r) => (r.needs_cost ? Number(costs[r.part_id]) : null);
    const cost = (r) => r.needs_cost && <CostBox r={r} value={costs[r.part_id] ?? ''} onChange={(v) => setCosts((c) => ({ ...c, [r.part_id]: v }))} />;

    function toggle(partId) {
        setSelected((s) => {
            const next = new Set(s);
            next.has(partId) ? next.delete(partId) : next.add(partId);
            return next;
        });
    }

    function createPos() {
        router.post(route('inventory.reorder.create-pos'), {
            branch_id: branchId,
            rows: [...asked.map((r) => ({ part_id: r.part_id, qty: r.suggested_qty, supplier_id: r.preferred_supplier_id, cost: costOf(r), customer_line_id: r.customer_line_id, job_part_id: r.job_part_id, requisition_line_id: r.requisition_line_id })), ...chosen.map((r) => ({
                part_id: r.part_id,
                qty: Number(qtys[r.part_id]) || r.suggested_qty,
                supplier_id: r.preferred_supplier_id,
                cost: costOf(r),
            }))],
        });
    }

    return (
        <ModuleLayout
            navConfig={navConfig}
            title="What to order"
            breadcrumbs={[
                { label: 'Inventory', href: route('modules.show', 'inventory') },
                { label: 'What to order' },
            ]}
        >
            <Head title="What to order" />

            <div className="space-y-4">
                <div className="flex flex-wrap items-center gap-3">
                    <button
                        onClick={createPos}
                        disabled={total === 0 || missingSupplier.length > 0 || missingCost.length > 0 || tooMany.length > 0 || !branchId}
                        title={missingSupplier.length > 0
                            ? `No preferred supplier for: ${missingSupplier.map((r) => r.part_number).join(', ')}`
                            : missingCost.length > 0 ? `Fill in what it costs: ${missingCost.map((r) => r.part_number).join(', ')}` : tooMany.length > 0 ? `Order no more than was approved: ${tooMany.map((r) => r.part_number).join(', ')}` : total === 0 ? 'Select at least one part' : undefined}
                        className="ml-auto inline-flex items-center gap-2 rounded-lg bg-orange-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-orange-800 disabled:opacity-40 disabled:cursor-not-allowed"
                    >
                        <ShoppingCart className="w-4 h-4" />
                        Create order{total > 1 ? 's' : ''} ({total})
                    </button>
                </div>

                {suppliedBy && <p role="status" className="rounded-lg border border-sky-200 bg-sky-50 px-4 py-2.5 text-base text-sky-900">This branch gets its stock from {suppliedBy}. Order here only what they do not keep.</p>}

                {missingSupplier.length > 0 && (
                    <p className="rounded-lg bg-amber-50 border border-amber-200 px-4 py-2.5 text-sm text-amber-800">
                        {missingSupplier.map((r) => r.part_number).join(', ')} — no supplier chosen yet.
                        Untick them, or choose a supplier on the line.
                    </p>
                )}

                {errors.rows && <p role="alert" className="rounded-lg border border-red-300 bg-red-50 px-4 py-2.5 text-red-800">{errors.rows}</p>}

                {forJobs.length > 0 && (
                    <section className="rounded-xl border border-red-300 bg-white p-5">
                        <h2 className="mb-2">Cars in the workshop are waiting for these</h2>
                        <FindRows><ul className="divide-y divide-slate-200">
                            {forJobs.map((r) => (
                                <li key={r.job_part_id} className="flex flex-wrap items-center gap-4 py-2.5">
                                    <input type="checkbox" aria-label={`Order ${r.part_number} for ${r.job_number}`} checked={!skippedJobs.includes(r.job_part_id)} onChange={(e) => setSkippedJobs(e.target.checked ? skippedJobs.filter((x) => x !== r.job_part_id) : [...skippedJobs, r.job_part_id])} className="rounded border-slate-300 text-orange-600" />
                                    <span className="min-w-0 flex-1">{r.suggested_qty} × <EntityLink type="part" id={r.part_id} label={r.part_number} mono className="font-semibold" /> {r.description}
                                        <span className="block text-sm text-slate-700">For <EntityLink type="job" id={r.job_id} label={r.job_number} mono />{r.car && <> · <EntityLink type="vehicle" id={r.car_id} label={r.car} mono /></>}{r.promised_at && ` · needed by ${r.promised_at}`}</span></span>
                                    {cost(r)}
                                    <Supplier r={r} suppliers={suppliers} />
                                </li>
                            ))}
                        </ul></FindRows>
                    </section>
                )}

                {forCustomers.length > 0 && (
                    <section className="rounded-xl border border-amber-300 bg-white p-5">
                        <h2 className="mb-2">Customers are waiting for these</h2>
                        <FindRows><ul className="divide-y divide-slate-200">
                            {forCustomers.map((r) => (
                                <li key={r.customer_line_id} className="flex flex-wrap items-center gap-4 py-2.5">
                                    <input type="checkbox" aria-label={`Order ${r.part_number} for ${r.customer}`} checked={!skipped.includes(r.customer_line_id)} onChange={(e) => setSkipped(e.target.checked ? skipped.filter((x) => x !== r.customer_line_id) : [...skipped, r.customer_line_id])} />
                                    <span className="min-w-0 flex-1">{r.suggested_qty} × <EntityLink type="part" id={r.part_id} label={r.part_number} mono className="font-semibold" /> {r.description}
                                        <span className="block text-sm text-slate-700">For <EntityLink type="customer" id={r.customer_id} label={r.customer} /> · <EntityLink type="order" id={r.order_id} label={r.order_number} mono />{r.buy_unit && ` · bought by the ${r.buy_unit.toLowerCase()} of ${r.buy_factor}`}</span></span>
                                    {cost(r)}
                                    <Supplier r={r} suppliers={suppliers} />
                                </li>
                            ))}
                        </ul></FindRows>
                    </section>
                )}

                {forRequests.length > 0 && (
                    <section className="rounded-xl border border-sky-300 bg-white p-5">
                        <h2 className="mb-2">Staff asked for these</h2>
                        <FindRows><ul className="divide-y divide-slate-200">
                            {forRequests.map((r) => {
                                const now = requests[r.requisition_line_id];
                                return (
                                    <li key={r.requisition_line_id} className="flex flex-wrap items-center gap-4 py-2.5">
                                        <input type="checkbox" aria-label={`Order ${r.part_number} for ${r.requisition}`} checked={now.on} disabled={!r.in_use} title={r.in_use ? undefined : 'This part is not in use any more'} onChange={(e) => setRequest(r.requisition_line_id, { on: e.target.checked })} className="rounded border-slate-300 text-orange-600" />
                                        <span className="min-w-0 flex-1 basis-60"><EntityLink type="part" id={r.part_id} label={r.part_number} mono className="font-semibold" /> {r.description}
                                            <span className="block text-sm text-slate-700">{r.urgent && <strong className="font-semibold text-red-700">Urgent · </strong>}<EntityLink type="requisition" id={r.requisition_id} label={r.requisition} mono /> from {r.by}{r.needed_by && ` · needed by ${r.needed_by}`}{r.purpose && ` · ${r.purpose}`}{r.buy_unit && ` · bought by the ${r.buy_unit.toLowerCase()} of ${r.buy_factor}`}</span></span>
                                        <label className="flex items-center gap-2 text-sm text-slate-800"><input type="number" min="0.01" max={r.suggested_qty} step="any" value={now.qty} aria-label={`How many of ${r.part_number}`} onChange={(e) => setRequest(r.requisition_line_id, { qty: e.target.value })} className="w-24 rounded-lg border border-slate-300 px-2 text-right tabular-nums" /> of {r.suggested_qty}</label>
                                        {cost(r)}
                                        <Select aria-label={`Supplier for ${r.part_number}`} value={now.supplier} onChange={(e) => setRequest(r.requisition_line_id, { supplier: e.target.value })} className="w-56 rounded-lg border border-slate-300 bg-white px-3 text-sm">
                                            <option value="">Choose a supplier…</option>
                                            {suppliers.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                                        </Select>
                                    </li>
                                );
                            })}
                        </ul></FindRows>
                    </section>
                )}

                {rows.length === 0 ? (
                    <div className="bg-white rounded-xl shadow-sm border border-slate-100">
                        <EmptyState
                            icon={RefreshCw}
                            title="Nothing is running low"
                            message="Set the lowest quantity for each part on the Stock on hand screen. A part shows here when it drops to that number."
                        />
                    </div>
                ) : (
                    <div className="bg-white rounded-xl shadow-sm border border-slate-100 overflow-x-auto">
                        <FindRows><table className="w-full text-sm">
                            <thead>
                                <tr className="text-left text-xs text-slate-600 border-b border-slate-100">
                                    <th className="pl-6 py-3 w-10"></th>
                                    <th className="px-3 py-3">Part</th>
                                    <th className="px-3 py-3">Branch</th>
                                    <th className="px-3 py-3 text-right">Available</th>
                                    <th className="px-3 py-3 text-right">Order when below</th>
                                    <th className="px-3 py-3 text-right w-28">Order qty</th>
                                    <th className="px-6 py-3">Preferred supplier</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-50">
                                {rows.map((r) => (
                                    <tr key={r.stock_level_id} className={selected.has(r.part_id) ? '' : 'opacity-50'}>
                                        <td className="pl-6 py-2.5">
                                            <input
                                                type="checkbox"
                                                checked={selected.has(r.part_id)}
                                                onChange={() => toggle(r.part_id)}
                                                aria-label={`Include ${r.part_number}`}
                                                className="rounded border-slate-300 text-orange-600"
                                            />
                                        </td>
                                        <td className="px-3 py-2.5">
                                            <EntityLink type="part" id={r.part_id} label={r.part_number} mono className="font-semibold" />
                                            <span className="block text-xs text-slate-600">{r.description}</span>
                                            {r.coming > 0 && <span className="block text-xs font-medium text-sky-900">{r.coming} on order or on the way{r.enough ? ': enough' : ''}</span>}
                                            {r.staff_asked > 0 && <span className="block text-xs font-medium text-sky-900">Staff asked for {r.staff_asked}: see above</span>}
                                            {r.missed > 0 && <span className="block text-xs font-medium text-amber-900">Customers asked for {r.missed} we did not have</span>}
                                        </td>
                                        <td className="px-3 py-2.5"><EntityLink type="branch" id={r.branch_id} label={r.branch} muted /></td>
                                        <td className="px-3 py-2.5 text-right tabular-nums text-red-600 font-semibold">{r.available}</td>
                                        <td className="px-3 py-2.5 text-right tabular-nums text-slate-500">{r.reorder_point}</td>
                                        <td className="px-3 py-2.5">
                                            <input
                                                type="number" step="1" min="1"
                                                value={qtys[r.part_id] ?? r.suggested_qty}
                                                aria-label={`Order quantity for ${r.part_number}`}
                                                onChange={(e) => setQtys((q) => ({ ...q, [r.part_id]: e.target.value }))}
                                                className="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm text-right tabular-nums"
                                            />
                                            {r.buy_unit && <span className="mt-1 block text-right text-xs text-slate-600">= {Math.ceil((Number(qtys[r.part_id]) || 0) / r.buy_factor)} × {r.buy_unit.toLowerCase()} of {r.buy_factor}</span>}
                                        </td>
                                        <td className="px-6 py-2.5">
                                            <Supplier r={r} suppliers={suppliers} />
                                            {cost(r)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table></FindRows>
                    </div>
                )}
            </div>
        </ModuleLayout>
    );
}

/** We never bought this part: ask what the supplier charges. */
function CostBox({ r, value, onChange }) {
    return (
        <label className="mt-1 flex items-center gap-2 text-sm text-slate-800">
            Cost of one{r.buy_unit ? ` ${r.buy_unit.toLowerCase()}` : ''}, before VAT
            <input type="number" min="0.01" step="0.01" value={value} onChange={(e) => onChange(e.target.value)} className="w-28 rounded-lg border border-slate-300 px-3 text-right tabular-nums" />
        </label>
    );
}

/** The preferred supplier, or a list to choose one. */
function Supplier({ r, suppliers }) {
    return r.preferred_supplier ? (
        <EntityLink type="supplier" id={r.preferred_supplier_id} label={r.preferred_supplier} />
    ) : (
        <Select
            aria-label={`Set preferred supplier for ${r.part_number}`}
            defaultValue=""
            onChange={(e) => e.target.value && router.post(route('inventory.reorder.preferred-supplier'), {
                part_id: r.part_id, supplier_id: e.target.value,
            }, { preserveScroll: true })}
            className="rounded-lg border border-amber-300 bg-amber-50/50 px-2 py-1.5 text-xs"
        >
            <option value="">set supplier…</option>
            {suppliers.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
        </Select>
    );
}
