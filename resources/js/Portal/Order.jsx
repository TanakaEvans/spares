import { Link, router } from '@inertiajs/react';
import ConfirmDialog from '@/Components/ConfirmDialog';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { useState } from 'react';
import { Card, day, Layout, quiet, STATUS, Tag } from './kit';

export default function Order({ order }) {
    const [asking, setAsking] = useState(false);
    return (
        <Layout title={`Order ${order.number}`} page="orders">
            <Card>
                <p className="flex flex-wrap items-center gap-3 text-base"><Tag of={STATUS} is={order.status} />{day(order.date)}{order.branch && `, ${order.branch}`}{order.order_number && `, your number ${order.order_number}`}</p>
                {order.reason && <p className="mt-2 text-base">{order.reason}</p>}
                {order.note && <p className="mt-2 text-base">You wrote: “{order.note}”</p>}
                <ul className="mt-3 divide-y divide-slate-200 border-t border-slate-200">{order.lines.map((l) => (
                    <li key={l.id} className="flex flex-wrap items-center gap-x-6 gap-y-1 py-3 text-base">
                        <span className="min-w-0 basis-full sm:basis-0 sm:flex-1"><b className="font-mono font-semibold">{l.part_number}</b><span className="block">{l.description}</span>{l.coming > 0 && <span className="block text-blue-900">{l.coming} still to come</span>}</span>
                        <span>{l.qty} ×</span><MoneyDisplay amount={l.total} className="min-w-28 text-right font-semibold" />
                    </li>
                ))}</ul>
                <p className="border-t border-slate-300 pt-3 text-right text-xl font-semibold">Total: <MoneyDisplay amount={order.total} /></p>
                {order.deposits > 0 && <p className="text-right text-base">With <MoneyDisplay amount={order.deposits} /> deposit until the old parts are back</p>}
                <div className="mt-4 flex flex-wrap gap-3">
                    {order.invoice && <a href={route('paper', ['invoice', order.invoice.id])} target="_blank" rel="noreferrer" className={quiet}>Open invoice {order.invoice.document_number}</a>}
                    {order.status === 'to_confirm' && <button type="button" onClick={() => setAsking(true)} className={quiet}>Take this order back</button>}
                    <Link href={route('orders')} className={quiet}>All orders</Link>
                </div>
            </Card>
            <ConfirmDialog open={asking} onCancel={() => setAsking(false)} title="Take this order back?" message="We have not started on it yet, so nothing is lost." confirmLabel="Take it back" onConfirm={() => router.post(route('orders.take-back', order.id), {}, { onFinish: () => setAsking(false) })} />
        </Layout>
    );
}
