import { Link, router } from '@inertiajs/react';
import { Check, ChevronRight } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import ApprovalList from '@/Components/ApprovalList';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { Card, crumbs, navConfig, primary, quiet } from '@/Components/MyBusiness';
import { useCan } from '@/lib/can';

function Change({ now, before, period }) {
    if (!before) return null;
    const pct = Math.round(((now - before) / Math.abs(before)) * 100);
    const than = { today: 'the same day last week', week: 'last week so far', month: 'last month so far' }[period];
    return <span className={`text-sm ${pct < 0 ? 'text-red-700' : 'text-green-700'}`}>{pct < 0 ? '▼' : '▲'} {Math.abs(pct)}% against {than}</span>;
}

function Figure({ label, amount, href, children }) {
    const body = <><span className="block text-base text-slate-600">{label}</span><strong className="block text-2xl font-bold text-slate-900"><MoneyDisplay amount={amount} /></strong>{children}</>;
    return href ? <Link href={href} className="block rounded-xl border border-slate-200 bg-white p-4 hover:border-orange-600">{body}</Link> : <div className="rounded-xl border border-slate-200 bg-white p-4">{body}</div>;
}

export default function Overview({ period, periods, total, branches, needs, approvals, setup, backup }) {
    const { can } = useCan();
    const open = (name, params) => (can(name) ? route(name, params) : null);
    const showProfit = total.profit !== null;
    const cols = [
        { key: 'sales', label: 'Sales', money: true }, ...(showProfit ? [{ key: 'profit', label: 'Profit on sales', money: true }] : []), { key: 'money_in', label: 'Money in', money: true },
        { key: 'late', label: 'Late', money: true, warn: true }, { key: 'low_stock', label: 'Running low', warn: true },
    ];
    const cell = (b, c) => <span className={c.warn && b[c.key] > 0 ? 'font-semibold text-amber-800' : ''}>{c.money ? <MoneyDisplay amount={b[c.key]} /> : b[c.key]}</span>;
    const visit = (b) => router.post(route('branch.switch'), { to: b.id }, { preserveScroll: true });

    return (
        <ModuleLayout navConfig={navConfig} title="Overview" breadcrumbs={crumbs({ label: 'Overview' })}>
            <div className="space-y-5">
                {setup && <Link href={route('my-business.setup')} className="flex items-center gap-4 rounded-xl border border-orange-200 bg-orange-50 p-4 hover:border-orange-600">
                    <span className="flex-1"><strong className="block text-base">First steps: {setup.done} of {setup.of} done</strong><span className="text-base text-slate-700">Next: {setup.next}</span></span><ChevronRight className="h-6 w-6 text-orange-700" />
                </Link>}

                <div className="flex flex-wrap gap-2" role="group" aria-label="Period">
                    {Object.entries(periods).map(([key, label]) => <Link key={key} href={route('my-business.overview', { period: key })} preserveScroll aria-current={key === period ? 'true' : undefined} className={`${quiet} aria-[current]:border-orange-700 aria-[current]:bg-orange-700 aria-[current]:text-white`}>{label}</Link>)}
                </div>

                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <Figure label="Sales" amount={total.sales} href={open('reports.sales.index')}><Change now={total.sales} before={total.sales_before} period={period} /></Figure>
                    {showProfit && <Figure label="Profit on sales" amount={total.profit} href={open('finance.reports.income-statement')}><span className="text-sm text-slate-600">Sales less the cost of parts, before VAT</span></Figure>}
                    <Figure label="Money in" amount={total.money_in} href={open('reports.cashup')}><span className="text-sm text-slate-600">Cash, card and transfers</span></Figure>
                    <Figure label="Owed to us now" amount={total.owed} href={open('reports.customers.index')}>{total.late > 0 && <span className="text-sm text-amber-800"><MoneyDisplay amount={total.late} /> is late</span>}</Figure>
                </div>

                <Card title="Needs you">
                    {approvals.length === 0 && needs.length === 0 && <p className="flex items-center gap-2 text-base text-green-800"><Check className="h-5 w-5" /> Nothing needs you now.</p>}
                    {approvals.length > 0 && <ApprovalList items={approvals} />}
                    {needs.length > 0 && <ul className={approvals.length > 0 ? 'mt-4 border-t border-slate-200 pt-2' : ''}>{needs.map((n) => (
                        <li key={n.label}><Link href={n.url} className="flex min-h-11 items-center gap-2 rounded-lg px-2 text-base hover:bg-slate-50"><strong className="tabular-nums">{n.count}</strong> {n.label}<ChevronRight className="ml-auto h-5 w-5 text-slate-500" /></Link></li>
                    ))}</ul>}
                </Card>

                {branches.length > 1 && <Card title="Branches">
                    <table className="hidden w-full text-base md:table">
                        <thead><tr className="border-b border-slate-200 text-left text-sm text-slate-600"><th className="py-2">Branch</th>{cols.map((c) => <th key={c.key} className="py-2 text-right">{c.label}</th>)}<th className="py-2 text-right">Signed in today</th></tr></thead>
                        <tbody>{branches.map((b) => (
                            <tr key={b.id} className="border-b border-slate-100 last:border-0"><td className="py-2"><button type="button" onClick={() => visit(b)} className="min-h-11 text-left font-semibold text-orange-800 underline">{b.name}</button></td>
                                {cols.map((c) => <td key={c.key} className="py-2 text-right tabular-nums">{cell(b, c)}</td>)}<td className="py-2 text-right tabular-nums">{b.people_in} of {b.people}</td></tr>
                        ))}</tbody>
                    </table>
                    <ul className="divide-y divide-slate-200 md:hidden">{branches.map((b) => (
                        <li key={b.id} className="py-3 first:pt-0"><button type="button" onClick={() => visit(b)} className="min-h-11 text-lg font-semibold text-orange-800 underline">{b.name}</button>
                            <dl className="grid grid-cols-2 gap-x-4 gap-y-1 text-base">{cols.map((c) => <div key={c.key}><dt className="inline text-slate-600">{c.label}: </dt><dd className="inline tabular-nums">{cell(b, c)}</dd></div>)}<div><dt className="inline text-slate-600">Signed in: </dt><dd className="inline">{b.people_in} of {b.people}</dd></div></dl></li>
                    ))}</ul>
                </Card>}

                {backup && <p className={`text-base ${backup.ok ? 'text-slate-600' : 'font-semibold text-red-700'}`}>{backup.when ? `Last safety copy: ${backup.when}` : 'There is no safety copy yet.'}{backup.ok ? ' ✓' : ' Ask for help if this does not change by tomorrow.'}</p>}
            </div>
        </ModuleLayout>
    );
}
