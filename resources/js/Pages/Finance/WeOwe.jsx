import { today } from '@/lib/local';
import { useState } from 'react';
import { Link } from '@inertiajs/react';
import { ChevronDown, CheckCircle2 } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import EntityLink from '@/Components/EntityLink';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { Card, crumbs, day, navConfig, primary, quiet } from '@/Components/MoneyPages';
import FindRows from '@/Components/FindRows';
import { useCan } from '@/lib/can';

const now = today();

function Supplier({ s }) {
    const { can } = useCan();
    const [open, setOpen] = useState(false);
    return (
        <li className="py-4">
            <div className="flex flex-wrap items-center gap-x-6 gap-y-3">
                <div className="min-w-0 flex-1 basis-56 text-base"><EntityLink type="supplier" id={s.supplier_id} label={s.name} className="font-semibold" />
                    <span className={`block text-sm ${s.late > 0 ? 'text-red-700' : 'text-slate-600'}`}>{s.late > 0 ? <>Late: <MoneyDisplay amount={s.late} /></> : <>Next is due {day(s.oldest_due)}</>}</span></div>
                <span className="text-right text-xl font-semibold"><MoneyDisplay amount={s.total} /></span>
                <div className="flex gap-2">
                    <button type="button" aria-expanded={open} onClick={() => setOpen(!open)} className={quiet}>What for?<ChevronDown className={`h-5 w-5 transition-transform ${open ? 'rotate-180' : ''}`} /></button>
                    {can('finance.payments.create') && <Link href={route('finance.payments.create', { supplier_id: s.supplier_id })} className={quiet}>Pay</Link>}
                </div>
            </div>
            {open && <ul className="mt-3 divide-y divide-slate-100 rounded-lg bg-slate-50 px-4">
                {s.items.map((i) => <li key={`${i.kind}${i.id}`} className="flex flex-wrap items-center gap-x-4 py-2 text-base"><span className="min-w-0 flex-1 basis-48"><EntityLink type={i.kind === 'bill' ? 'expense' : 'supplier_invoice'} id={i.id} label={i.number} /> <span className="text-slate-600">{i.what}</span></span>
                    <span className={i.due < now ? 'text-red-700' : 'text-slate-700'}>due {day(i.due)}</span><MoneyDisplay amount={i.owing} /></li>)}
                {s.credit > 0 && <li className="flex py-2 text-base text-slate-700"><span className="flex-1">Paid ahead or sent back</span>− <MoneyDisplay amount={s.credit} /></li>}
            </ul>}
        </li>
    );
}

export default function WeOwe({ suppliers, calendar, totals }) {
    const { can } = useCan();
    const days = calendar.filter((d) => d.amount > 0);
    return (
        <ModuleLayout navConfig={navConfig} title="Whom we owe" breadcrumbs={crumbs({ label: 'Whom we owe' })}>
            <div className="max-w-5xl space-y-5">
                <div className="flex flex-wrap items-end gap-x-8 gap-y-3">
                    {[['Together', totals.total], ['Late', totals.late, true], ['Due in the next 7 days', totals.soon]].map(([l, v, bad]) => <p key={l} className="text-base text-slate-700">{l}<span className={`block text-3xl font-bold ${bad && v > 0 ? 'text-red-700' : 'text-slate-900'}`}><MoneyDisplay amount={v} decimals={0} /></span></p>)}
                    {can('finance.payment-run.index') && suppliers.length > 1 && <Link href={route('finance.payment-run.index')} className={`${primary} ml-auto`}>Pay many at once</Link>}
                </div>
                {days.length > 0 && <Card title="To pay in the next 30 days"><ul className="flex flex-wrap gap-2">{days.map((d) => <li key={d.date} className="rounded-lg border border-slate-200 px-3 py-2 text-base text-slate-800">{d.date === now ? 'Today' : d.day}<strong className="block"><MoneyDisplay amount={d.amount} decimals={0} /></strong></li>)}</ul></Card>}
                <Card>{suppliers.length === 0 ? <p className="flex items-center gap-2 text-base text-slate-700"><CheckCircle2 className="h-6 w-6 text-green-700" />We owe nobody anything.</p> : <FindRows><ul className="divide-y divide-slate-200">{suppliers.map((s) => <Supplier key={s.supplier_id} s={s} />)}</ul></FindRows>}</Card>
                {suppliers.length > 0 && <div className="flex gap-3 text-base">Download: {['csv', 'pdf'].map((f) => <a key={f} href={route('finance.we-owe.export', { format: f })} className="font-medium text-orange-800 underline">{f.toUpperCase()}</a>)}</div>}
            </div>
        </ModuleLayout>
    );
}
