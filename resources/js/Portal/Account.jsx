import { Link } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { Card, day, Layout, Pages, quiet } from './kit';

const KINDS = [['invoice', 'Invoices'], ['quote', 'Quotes'], ['credit', 'Credit notes']];
const BANK = [['bank_name', 'Bank'], ['bank_account_name', 'Name'], ['bank_account_number', 'Account number'], ['bank_branch_code', 'Branch code']];

export default function Account({ owes, late, limit, open, bank, reference, statement, papers, show }) {
    return (
        <Layout title="Your account" page="account">
            {late > 0 && <p role="status" className="rounded-xl border border-amber-300 bg-amber-50 p-4 text-base text-amber-950"><b className="font-semibold"><MoneyDisplay amount={late} /> is late.</b> Please pay it soon, so your account stays open.</p>}
            <div className="grid gap-4 md:grid-cols-2">
                <Card title={owes < 0 ? 'We owe you' : 'You owe'}>
                    <p className="text-3xl font-semibold"><MoneyDisplay amount={Math.abs(owes)} /></p>
                    {limit > 0 && <p className="mt-1 text-base">Your credit limit is <MoneyDisplay amount={limit} />.</p>}
                    <a href={route('paper', ['statement', 0])} target="_blank" rel="noreferrer" className={`${quiet} mt-3`}><FileText className="h-5 w-5" />Statement</a>
                </Card>
                {Object.keys(bank).length > 0 && <Card title="Pay into this account">
                    <dl className="space-y-1 text-base">{BANK.filter(([k]) => bank[k]).map(([k, label]) => <div key={k}><dt className="inline">{label}: </dt><dd className="inline font-semibold">{bank[k]}</dd></div>)}<div><dt className="inline">Write with it: </dt><dd className="inline font-semibold">{reference}</dd></div></dl>
                </Card>}
            </div>
            {open.length > 0 && <Card title="Still to pay">
                <ul className="divide-y divide-slate-200">{open.map((r) => (
                    <li key={r.id} className="flex flex-wrap items-center gap-x-6 gap-y-1 py-3 text-base">
                        <span className="min-w-0 flex-1"><a href={route('paper', ['invoice', r.id])} target="_blank" rel="noreferrer" className="font-semibold underline">{r.document_number}</a><span className={`block ${r.late ? 'font-medium text-red-800' : ''}`}>{r.late ? 'Was due' : 'Due'} {day(r.due_date)}</span></span>
                        <MoneyDisplay amount={r.outstanding} className="font-semibold" />
                    </li>
                ))}</ul>
            </Card>}
            <Card title="Your papers">
                <div className="mb-3 flex flex-wrap gap-2">{KINDS.map(([k, label]) => <Link key={k} href={route('account', { show: k })} preserveScroll aria-current={show === k ? 'true' : undefined} className={`${quiet} aria-[current=true]:border-orange-700 aria-[current=true]:bg-orange-50`}>{label}</Link>)}</div>
                {papers.data.length === 0 && <p className="text-base">Nothing here yet.</p>}
                <ul className="divide-y divide-slate-200">{papers.data.map((d) => (
                    <li key={d.id}><a href={route('paper', [show, d.id])} target="_blank" rel="noreferrer" className="flex min-h-14 flex-wrap items-center gap-x-6 py-2 text-base hover:bg-slate-50">
                        <span className="min-w-0 flex-1"><b className="font-semibold underline">{d.number}</b><span className="block">{day(d.date)}{d.order_number && `, your number ${d.order_number}`}</span></span><MoneyDisplay amount={d.total} className="font-semibold" /></a></li>
                ))}</ul>
                <Pages of={papers} />
            </Card>
            {statement.length > 0 && <Card title="Last movements">
                <ul className="divide-y divide-slate-200">{statement.map((r, i) => (
                    <li key={i} className="flex flex-wrap items-center gap-x-6 py-2 text-base"><span className="min-w-0 flex-1">{r.date}, {r.detail} {r.ref}</span><span>{r.debit > 0 ? "" : "− "}<MoneyDisplay amount={r.debit > 0 ? r.debit : r.credit} /></span></li>
                ))}</ul>
            </Card>}
        </Layout>
    );
}
