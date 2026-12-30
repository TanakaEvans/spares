import { useState } from 'react';
import { Head, useForm } from '@inertiajs/react';
import { Award } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/sales';
import ListToolbar from '@/Components/ListToolbar';
import EntityLink from '@/Components/EntityLink';
import { useListFilter } from '@/lib/listFilters';
import { useCan } from '@/lib/can';
import Button from '@/Components/Button';
import FindRows from '@/Components/FindRows';

/** The customer uses points: how many, and what for. */
function UsePoints({ customer, onDone }) {
    const { data, setData, post, processing, errors } = useForm({ points: '', for: '' });
    return (
        <form className="flex flex-wrap items-end gap-2 px-4 pb-3" onSubmit={(e) => { e.preventDefault(); post(route('customers.loyalty.use', customer.customer_id), { preserveScroll: true, onSuccess: onDone }); }}>
            <label className="w-24">Points<input type="number" min="1" max={customer.points} value={data.points} onChange={(e) => setData('points', e.target.value)} autoFocus required /></label>
            <label className="min-w-40 flex-1">What for<input value={data.for} onChange={(e) => setData('for', e.target.value)} placeholder="Free wiper blades" maxLength={120} required /></label>
            <Button type="submit" disabled={processing}>Use</Button>
            {(errors.points || errors.for) && <p role="alert" className="w-full text-sm text-red-700">{errors.points ?? errors.for}</p>}
        </form>
    );
}

export default function LoyaltyIndex({ balances, recent, earnRate, filters = {} }) {
    const filter = useListFilter('customers.loyalty.index', filters);
    const { can } = useCan();
    const [open, setOpen] = useState(null);
    return (
        <ModuleLayout navConfig={navConfig} title="Loyalty Programme" breadcrumbs={[{ label: 'Customers', href: route('modules.show', 'customers') }, { label: 'Loyalty Programme' }]}>
            <Head title="Loyalty Programme" />
            <div className="max-w-4xl space-y-4">
                <ListToolbar
                    filters={filters}
                    onFilter={filter}
                    searchPlaceholder="Customer name…"
                    searchClass="w-64"
                />
                <div className="flex items-center gap-3 text-sm text-slate-500">
                    <span>A customer with a name gets <strong className="text-slate-900">{earnRate}</strong> {earnRate === 1 ? 'point' : 'points'} for each 1 spent at the counter. Change it in All settings, Sales.</span>
                </div>
                <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <div className="rounded-xl border border-slate-100 bg-white overflow-hidden">
                        <div className="px-4 py-2.5 border-b border-slate-100"><h2 className="text-base font-semibold text-slate-900">Point balances</h2></div>
                        {balances.length === 0 ? (
                            <div className="py-10 text-center text-sm text-slate-600"><Award className="w-8 h-8 mx-auto mb-2 text-slate-500" />No points earned yet.</div>
                        ) : (
                            <FindRows><table className="w-full text-sm"><tbody className="divide-y divide-slate-50">
                                {balances.map((b) => (
                                    <tr key={b.customer_id}><td className="px-4 py-2"><EntityLink type="customer" id={b.customer_id} label={b.customer} />
                                        {can('customers.loyalty.use') && b.points > 0 && <button type="button" onClick={() => setOpen(open === b.customer_id ? null : b.customer_id)} className="ml-3 text-sm font-medium text-orange-700 underline">Use points</button>}
                                        {open === b.customer_id && <UsePoints customer={b} onDone={() => setOpen(null)} />}</td><td className="px-4 py-2 text-right tabular-nums font-semibold text-slate-800">{b.points.toLocaleString()} pts</td></tr>
                                ))}
                            </tbody></table></FindRows>
                        )}
                    </div>
                    <div className="rounded-xl border border-slate-100 bg-white overflow-hidden">
                        <div className="px-4 py-2.5 border-b border-slate-100"><h2 className="text-base font-semibold text-slate-900">Recent activity</h2></div>
                        {recent.length === 0 ? (
                            <div className="py-10 text-center text-sm text-slate-600">No activity.</div>
                        ) : (
                            <FindRows><ul className="divide-y divide-slate-50">
                                {recent.map((e) => (
                                    <li key={e.id} className="px-4 py-2 flex items-center justify-between text-sm"><span className="text-slate-600"><EntityLink type="customer" id={e.customer_id} label={e.customer} /> · {e.reason}</span><span className={`tabular-nums font-medium ${e.points >= 0 ? 'text-emerald-600' : 'text-red-600'}`}>{e.points >= 0 ? '+' : ''}{e.points}</span></li>
                                ))}
                            </ul></FindRows>
                        )}
                    </div>
                </div>
            </div>
        </ModuleLayout>
    );
}
