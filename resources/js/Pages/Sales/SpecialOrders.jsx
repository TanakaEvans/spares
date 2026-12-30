import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { MessageCircle } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/sales';
import CancelSpecial from '@/Components/CancelSpecial';
import EntityLink from '@/Components/EntityLink';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { Card, day, primary, quiet, useErrors } from '@/Components/MoneyPages';
import FindRows from '@/Components/FindRows';

/** Parts ordered for one customer: who must be told, and what is still on its way. */
export default function SpecialOrders({ orders }) {
    const errors = useErrors();
    const [cancel, setCancel] = useState(null);
    const here = orders.filter((o) => o.status === 'here');
    const waiting = orders.filter((o) => o.status === 'waiting');
    const Parts = ({ o }) => <ul>{o.parts.map((p, i) => <li key={i} className="text-slate-800">{p.qty} × <EntityLink type="part" id={p.id} label={p.number} mono />{p.waiting > 0 && ` · ${p.waiting} still to come`}</li>)}</ul>;

    return (
        <ModuleLayout navConfig={navConfig} title="Ordered for customers" breadcrumbs={[{ label: 'Sell', href: route('modules.show', 'sales') }, { label: 'Ordered for customers' }]}
            actions={<Link href={route('sales.orders.create')} className={primary}>New order</Link>}>
            <Head title="Ordered for customers" />
            <div className="space-y-5">
                {errors.special && <p role="alert" className="rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-red-800">{errors.special}</p>}
                <Card title="The parts are here: tell the customer">
                    {here.length === 0 ? <p className="text-slate-700">Nobody is waiting to be told.</p> : (
                        <FindRows><ul className="divide-y divide-slate-200">{here.map((o) => (
                            <li key={o.id} className="flex flex-wrap items-start gap-4 py-3">
                                <div className="min-w-0 flex-1">
                                    <p className="font-semibold text-slate-900"><EntityLink type="customer" id={o.customer_id} label={o.customer} /> {o.phone && <span className="font-normal text-slate-700">{o.phone}</span>}</p>
                                    <Parts o={o} />
                                    <p className="text-sm text-slate-700">Here since {day(o.here_on)}{o.told_on ? ` · told on ${day(o.told_on)}` : ' · not told yet'} · to pay <MoneyDisplay amount={o.left} /></p>
                                    {o.not_collected && <p className="text-sm font-medium text-amber-900">Not collected for a long time. Call once more, or cancel the order.</p>}
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    {o.whatsapp && <a href={o.whatsapp} target="_blank" rel="noreferrer" onClick={() => router.post(route('sales.special-orders.told', o.id), {}, { preserveScroll: true })} className={quiet}><MessageCircle className="h-4 w-4" />WhatsApp</a>}
                                    {!o.told_on && <button type="button" className={quiet} onClick={() => router.post(route('sales.special-orders.told', o.id), {}, { preserveScroll: true })}>I called</button>}
                                    <button type="button" className={quiet} onClick={() => setCancel(o)}>Cancel</button>
                                    <Link href={route('sales.orders.show', o.order_id)} className={quiet}>Collect and pay</Link>
                                </div>
                            </li>
                        ))}</ul></FindRows>
                    )}
                </Card>
                <Card title="Still on its way">
                    {waiting.length === 0 ? <p className="text-slate-700">Nothing is on its way for a customer.</p> : (
                        <div className="overflow-x-auto"><FindRows><table className="w-full"><thead><tr><th>Asked on</th><th>Customer</th><th>Parts</th><th className="text-right">Deposit</th><th>Order</th><th /></tr></thead>
                            <tbody>{waiting.map((o) => (
                                <tr key={o.id}><td>{day(o.date)}</td><td><EntityLink type="customer" id={o.customer_id} label={o.customer} /></td><td><Parts o={o} /></td><td className="text-right tabular-nums"><MoneyDisplay amount={o.deposit} /></td>
                                    <td><EntityLink type="order" id={o.order_id} label={o.order_number} mono /></td><td className="text-right"><button type="button" className={quiet} onClick={() => setCancel(o)}>Cancel</button></td></tr>
                            ))}</tbody></table></FindRows></div>
                    )}
                </Card>
            </div>
            <CancelSpecial special={cancel} onClose={() => setCancel(null)} />
        </ModuleLayout>
    );
}
