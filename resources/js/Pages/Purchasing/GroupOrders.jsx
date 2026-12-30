import { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { Network } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/purchasing';
import EmptyState from '@/Components/EmptyState';
import EntityLink from '@/Components/EntityLink';
import { primary } from '@/Components/MyBusiness';
import Select from '@/Components/Select';
import FindRows from '@/Components/FindRows';
import { useCan } from '@/lib/can';

export default function GroupOrders({ rows, suppliers }) {
    const { can } = useCan();
    const { errors } = usePage().props;
    const [on, setOn] = useState(() => new Set(rows.filter((r) => r.supplier_id && !r.needs_cost).map((r) => r.key)));
    const [edits, setEdits] = useState({});
    const [busy, setBusy] = useState(false);
    const of = (r) => ({ qty: r.qty, supplier_id: r.supplier_id ?? '', cost: '', ...edits[r.key] });
    const edit = (r, more) => setEdits({ ...edits, [r.key]: { ...edits[r.key], ...more } });
    const toggle = (key) => setOn((was) => { const next = new Set(was); next.has(key) ? next.delete(key) : next.add(key); return next; });
    const chosen = rows.filter((r) => on.has(r.key));
    const missing = chosen.filter((r) => !of(r).supplier_id || !(Number(of(r).qty) > 0) || (r.needs_cost && !(Number(of(r).cost) > 0)));
    const send = () => router.post(route('purchasing.group-orders.store'), { rows: chosen.map((r) => ({ branch_id: r.branch_id, part_id: r.part_id, qty: of(r).qty, supplier_id: of(r).supplier_id, cost: of(r).cost || null })) }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const box = 'min-h-11 rounded-lg border border-slate-300 bg-white px-2 text-base';

    return (
        <ModuleLayout navConfig={navConfig} title="Order for all branches" breadcrumbs={[{ label: 'Buy', href: route('modules.show', 'purchasing') }, { label: 'Order for all branches' }]}
            actions={rows.length > 0 && can('purchasing.group-orders.store') && <button type="button" onClick={send} disabled={busy || chosen.length === 0 || missing.length > 0} className={primary}>Order {chosen.length} {chosen.length === 1 ? 'part' : 'parts'}</button>}>
            {rows.length === 0 ? <EmptyState icon={Network} title="No branch needs anything" message="A part shows here when a branch has its lowest quantity or less, and the store cannot give it." /> : (
                <div className="space-y-3">
                    {missing.length > 0 && <p role="status" className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-base text-amber-900">Fill in the supplier, how many and the cost for {missing.map((r) => r.part_number).join(', ')}, or untick them.</p>}
                    {errors.rows && <p role="alert" className="rounded-lg border border-red-300 bg-red-50 p-3 text-base text-red-800">{errors.rows}</p>}
                    <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white"><FindRows><table className="w-full text-base">
                        <thead><tr className="border-b border-slate-200 bg-slate-50 text-left"><th className="w-10 px-4 py-2.5"><span className="sr-only">Order</span></th><th scope="col" className="px-3 py-2.5">Part</th><th scope="col" className="px-3 py-2.5">Who needs it</th><th scope="col" className="px-3 py-2.5">Deliver to</th><th scope="col" className="px-3 py-2.5 text-right">How many</th><th scope="col" className="px-4 py-2.5">Supplier</th></tr></thead>
                        <tbody className="divide-y divide-slate-200">{rows.map((r) => (
                            <tr key={r.key} className={on.has(r.key) ? '' : 'text-slate-600'}>
                                <td className="px-4 py-2"><input type="checkbox" checked={on.has(r.key)} onChange={() => toggle(r.key)} aria-label={`Order ${r.part_number}`} className="h-5 w-5 accent-orange-700" /></td>
                                <td className="px-3 py-2"><EntityLink type="part" id={r.part_id} label={r.part_number} mono className="font-semibold" /><span className="block text-slate-600">{r.description}</span></td>
                                <td className="px-3 py-2">{r.for.map((b) => `${b.name} ${b.qty}`).join(', ')}</td><td className="px-3 py-2"><EntityLink type="branch" id={r.branch_id} label={r.branch} /></td>
                                <td className="px-3 py-2 text-right"><input type="number" min="1" step="1" value={of(r).qty} aria-label={`How many of ${r.part_number}`} onChange={(e) => edit(r, { qty: e.target.value })} className={`${box} w-24 text-right tabular-nums`} />{r.buy_unit && <span className="block text-slate-600">= {Math.ceil((Number(of(r).qty) || 0) / r.buy_factor)} × {r.buy_unit.toLowerCase()} of {r.buy_factor}</span>}</td>
                                <td className="px-4 py-2"><Select value={of(r).supplier_id} aria-label={`Supplier of ${r.part_number}`} onChange={(e) => edit(r, { supplier_id: e.target.value })} className={`${box} w-48`}><option value="">Choose</option>{suppliers.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</Select>
                                    {(r.needs_cost || !r.supplier_id) && <label className="mt-1 block text-slate-700">Cost{r.buy_unit ? ` of one ${r.buy_unit.toLowerCase()}` : ' of one'}, before VAT <input type="number" min="0.01" step="0.01" value={of(r).cost} onChange={(e) => edit(r, { cost: e.target.value })} className={`${box} w-24 text-right`} /></label>}</td>
                            </tr>
                        ))}</tbody>
                    </table></FindRows></div>
                </div>
            )}
        </ModuleLayout>
    );
}
