import { Link } from '@inertiajs/react';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { Card, day, Layout, Pages, STATUS, Tag } from './kit';

export default function Orders({ orders }) {
    return (
        <Layout title="Your orders" page="orders">
            <Card>
                {orders.data.length === 0 && <p className="text-base">No orders yet.</p>}
                <ul className="divide-y divide-slate-200">{orders.data.map((o) => (
                    <li key={o.id}><Link href={route('orders.show', o.id)} className="flex min-h-16 flex-wrap items-center gap-x-6 gap-y-1 py-3 text-base hover:bg-slate-50">
                        <span className="min-w-0 basis-full sm:basis-0 sm:flex-1"><b className="font-semibold">{o.number}</b><span className="block text-slate-800">{day(o.date)}{o.order_number && `, your number ${o.order_number}`}</span></span>
                        <Tag of={STATUS} is={o.status} /><MoneyDisplay amount={o.total} className="font-semibold" />
                    </Link></li>
                ))}</ul>
                <Pages of={orders} />
            </Card>
        </Layout>
    );
}
