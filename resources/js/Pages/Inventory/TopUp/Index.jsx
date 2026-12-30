import { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/inventory';
import EmptyState from '@/Components/EmptyState';
import EntityLink from '@/Components/EntityLink';
import StatusBadge from '@/Components/StatusBadge';
import { Truck } from 'lucide-react';
import { input, primary } from '@/Components/MyBusiness';
import Select from '@/Components/Select';
import FindRows from '@/Components/FindRows';
import { useCan } from '@/lib/can';
import { day } from '@/lib/local';

export default function TopUp({ stores, store, needs, runs }) {
    const { can } = useCan();
    const { errors } = usePage().props;
    const [qty, setQty] = useState(() => Object.fromEntries(needs.flatMap((b) => b.rows.map((r) => [`${b.id}|${r.part}`, r.give]))));
    const [off, setOff] = useState([]);
    const [driver, setDriver] = useState('');
    const [busy, setBusy] = useState(false);
    const lines = needs.filter((b) => !off.includes(b.id)).flatMap((b) => b.rows.map((r) => ({ branch_id: b.id, part_id: r.part, qty: Number(qty[`${b.id}|${r.part}`]) || 0 }))).filter((l) => l.qty > 0);
    const asked = needs.some((b) => b.rows.length > 0);
    const make = () => router.post(route('inventory.top-up.store'), { branch_id: store.id, driver, lines }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    return (
        <ModuleLayout navConfig={navConfig} title="Top up branches" breadcrumbs={[{ label: 'Stock', href: route('modules.show', 'inventory') }, { label: 'Top up branches' }]}>
            <div className="max-w-5xl space-y-5">
                {!store ? <EmptyState icon={Truck} title="No branch gets its stock from another one yet" message="Open the page of a branch, and choose under Head office where its stock comes from." /> : <>
                    {stores.length > 1 && <label className="flex items-center gap-3 text-base">From <Select value={store.id} onChange={(e) => router.get(route('inventory.top-up.index'), { branch_id: e.target.value })} className={`${input} max-w-xs`}>{stores.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</Select></label>}
                    {!asked && <EmptyState icon={Truck} title="No branch is running low" message="A part shows here when a branch has its lowest quantity or less, also counting what is on its way." />}
                    {needs.filter((b) => b.rows.length > 0).map((b) => (
                        <section key={b.id} className={`overflow-x-auto rounded-xl border border-slate-200 bg-white ${off.includes(b.id) ? 'opacity-60' : ''}`}>
                            <label className="flex min-h-12 cursor-pointer items-center gap-3 border-b border-slate-200 bg-slate-50 px-4 text-lg font-semibold"><input type="checkbox" checked={!off.includes(b.id)} onChange={(e) => setOff(e.target.checked ? off.filter((x) => x !== b.id) : [...off, b.id])} className="h-5 w-5 accent-orange-700" />{b.name}</label>
                            <FindRows><table className="w-full text-base"><thead><tr className="text-left text-slate-700"><th scope="col" className="px-4 py-2">Part</th><th scope="col" className="px-3 py-2 text-right">Has</th><th scope="col" className="px-3 py-2 text-right">On its way</th><th scope="col" className="px-3 py-2 text-right">Needs</th><th scope="col" className="px-4 py-2 text-right">Send</th></tr></thead>
                                <tbody className="divide-y divide-slate-200">{b.rows.map((r) => (
                                    <tr key={r.part}><td className="px-4 py-2"><EntityLink type="part" id={r.part} label={r.number} mono className="font-semibold" /> <span className="block text-slate-600">{r.words}</span></td>
                                        <td className="px-3 py-2 text-right tabular-nums">{r.have}</td><td className="px-3 py-2 text-right tabular-nums">{r.coming || ''}</td><td className="px-3 py-2 text-right tabular-nums">{r.wanted}</td>
                                        <td className="px-4 py-2 text-right"><input type="number" min="0" step="1" aria-label={`Send ${r.number} to ${b.name}`} value={qty[`${b.id}|${r.part}`] ?? ''} onChange={(e) => setQty({ ...qty, [`${b.id}|${r.part}`]: e.target.value })} className="min-h-11 w-24 rounded-lg border border-slate-300 px-2 text-right tabular-nums" />{r.give < r.wanted && <span className="block text-amber-900">{r.give === 0 ? 'None left here' : `Only ${r.give} for them`}</span>}</td></tr>
                                ))}</tbody></table></FindRows>
                        </section>
                    ))}
                    {asked && can('inventory.top-up.store') && <div className="flex flex-wrap items-end gap-3"><label className="text-base">Who drives?<input value={driver} maxLength={100} onChange={(e) => setDriver(e.target.value)} className={`mt-1 ${input}`} /></label>
                        <button type="button" onClick={make} disabled={busy || lines.length === 0} className={primary}>Make the delivery</button></div>}
                    {errors.lines && <p role="alert" className="text-base text-red-700">{errors.lines}</p>}
                </>}
                {runs.length > 0 && <section><h2 className="mb-2 text-lg font-semibold">Deliveries</h2><FindRows><ul className="divide-y divide-slate-200 rounded-xl border border-slate-200 bg-white text-base">{runs.map((r) => (
                    <li key={r.id} className="flex flex-wrap items-center gap-x-5 gap-y-1 p-4"><Link href={route('inventory.top-up.show', r.id)} className="font-semibold text-orange-800 underline">Delivery {r.id}</Link><span className="min-w-0 flex-1">{r.from} to {r.to || 'nobody'}{r.driver && `, ${r.driver} drives`}</span><span>{day(r.on)}</span><StatusBadge status={r.status === 'open' ? 'to_pick' : r.status === 'left' ? 'dispatched' : 'cancelled'} /></li>
                ))}</ul></FindRows></section>}
            </div>
        </ModuleLayout>
    );
}
