import { Head, Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/inventory';
import { Card, quiet } from '@/Components/MyBusiness';
import { day } from '@/Components/MoneyPages';
import FindRows from '@/Components/FindRows';

const row = 'flex min-h-16 items-center justify-between gap-3 py-3 text-base text-slate-900';

/** The start for somebody with a phone in their hand. */
export default function Phone({ takes, orders, mayStart }) {
    return (
        <ModuleLayout navConfig={navConfig} title="With a phone" breadcrumbs={[{ label: 'Stock', href: '/modules/inventory' }, { label: 'With a phone' }]}>
            <Head title="With a phone" />
            <div className="max-w-xl space-y-4">
                {takes && <Card title="Count stock">
                    {takes.length === 0 && <p className="text-base text-slate-800">Nobody is counting now.</p>}
                    <ul className="divide-y divide-slate-200">{takes.map((t) => (
                        <li key={t.id}><Link href={route('inventory.phone.count', t.id)} className={row}>
                            <span><b className="block font-semibold">{t.take_number}</b>{[t.branch, day(t.on)].filter(Boolean).join(', ')}. {t.counted} of {t.lines_count} parts counted</span><ChevronRight className="h-6 w-6 shrink-0" />
                        </Link></li>
                    ))}</ul>
                    {mayStart && <Link href={route('inventory.stock-takes.create')} className={`${quiet} mt-3`}>Start a new count</Link>}
                </Card>}
                {orders && <Card title="Receive goods">
                    {orders.length === 0 && <p className="text-base text-slate-800">Nothing is on order.</p>}
                    <FindRows><ul className="divide-y divide-slate-200">{orders.map((o) => (
                        <li key={o.id}><Link href={route('purchasing.grns.phone', o.id)} className={row}>
                            <span><b className="block font-semibold">{o.supplier}</b>{o.po_number}, {o.lines_count} {o.lines_count === 1 ? 'part' : 'parts'}{o.expected && `, expected ${day(o.expected)}`}{o.partly && '. A part of it came already'}</span><ChevronRight className="h-6 w-6 shrink-0" />
                        </Link></li>
                    ))}</ul></FindRows>
                </Card>}
            </div>
        </ModuleLayout>
    );
}
