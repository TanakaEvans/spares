import { Link } from '@inertiajs/react';
import { Card, Layout, price } from './kit';

export default function Today({ monthly, tiles, help, bank, approvals, owing, to_erase, lost, ...p }) {
    const todo = [[help, 'help requests to answer', 'help.index'], [bank, 'bank payments to match', 'money.index'], [approvals, 'waiting for a second person', 'approvals.index'], [to_erase, 'closed shops whose keeping time is over', 'businesses.index']].filter(([n]) => n > 0);
    return (
        <Layout title="Today">
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <Card><p className="text-slate-600">Income a month, before VAT</p><p className="text-3xl font-bold tabular-nums">{price(monthly)}</p><p className="text-sm text-slate-600">{p.new} new and {lost} lost this month</p></Card>
                {tiles.map((t) => (
                    <Link key={t.label} href={route('businesses.index', { show: t.show })} className="rounded-xl border border-slate-200 bg-white p-5 hover:border-slate-400">
                        <p className="text-slate-600">{t.label}</p><p className={`text-3xl font-bold tabular-nums ${t.bad && t.value > 0 ? 'text-red-700' : 'text-slate-900'}`}>{t.value}</p>
                    </Link>
                ))}
                <Card><p className="text-slate-600">Overdue to us</p><p className={`text-3xl font-bold tabular-nums ${owing > 0 ? 'text-red-700' : ''}`}>{price(owing)}</p></Card>
            </div>
            <Card title="To do" className="mt-5">{todo.length === 0 ? <p className="text-slate-600">Nothing is waiting.</p> : <ul className="space-y-2">{todo.map(([n, text, page]) => <li key={text}><Link href={route(page)} className="text-lg text-orange-800 underline">{n} {text}</Link></li>)}</ul>}</Card>
        </Layout>
    );
}
