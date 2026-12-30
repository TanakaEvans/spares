import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Printer, Banknote } from 'lucide-react';
import ConfirmDialog from '@/Components/ConfirmDialog';
import { place } from '@/lib/local';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/sales';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { StatTile } from '@/Components/Charts';
import NextStep from '@/Components/NextStep';
import { useCan } from '@/lib/can';
import { Over } from '@/Pages/Finance/Shifts';
import EntityLink from '@/Components/EntityLink';
import Select from '@/Components/Select';
import FindRows from '@/Components/FindRows';

const money = (n) => Number(n || 0).toFixed(2);

const at = (d) => new Date(d).toLocaleString(place(), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
const linkButton = 'inline-flex min-h-11 items-center font-medium text-orange-800 underline';

/** The fiscal day at the tax office: closed here, or by itself at the hour of the shop. */
function FiscalDay({ fiscal, branch, can }) {
    const [asking, setAsking] = useState(false);
    const { open, last, state, office } = fiscal;
    const report = (day) => route('reports.fiscal-day.print', day.id);
    return (
        <section className={`rounded-xl border p-5 text-base text-slate-900 ${state.status === 'fail' ? 'border-red-300 bg-red-50' : state.status === 'warn' ? 'border-amber-300 bg-amber-50' : 'border-slate-200 bg-white'}`}>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 className="text-lg font-semibold">{office}: {open ? `fiscal day ${open.no} is open` : 'no fiscal day is open'}</h2>
                    <p className="mt-1">{open ? `Since ${at(open.opened)}, ${open.receipts} receipt${open.receipts === 1 ? '' : 's'}.` : 'The next sale opens one.'} {state.words}</p>
                </div>
                {open && can('reports.fiscal-day.close') && <button type="button" onClick={() => setAsking(true)} className="min-h-11 rounded-lg border border-slate-400 bg-white px-4 font-semibold text-slate-900 hover:bg-slate-50">Close the fiscal day</button>}
            </div>
            <div className="mt-2 flex flex-wrap gap-x-6">
                {open && <a href={report(open)} target="_blank" rel="noreferrer" className={linkButton}>Print this day so far (X)</a>}
                {last && <a href={report(last)} target="_blank" rel="noreferrer" className={linkButton}>Print day {last.no}, closed {at(last.closed)} (Z)</a>}
            </div>
            <ConfirmDialog open={asking} onCancel={() => setAsking(false)} title={`Close fiscal day ${open?.no}?`} message="Do this when you stop selling for today. A sale after this opens a new fiscal day." confirmLabel="Close the day"
                onConfirm={() => router.post(route('reports.fiscal-day.close'), { branch_id: branch }, { preserveScroll: true, onFinish: () => setAsking(false) })} />
        </section>
    );
}

export default function CashupIndex({ cashup, branches, filters, inTill, foreignTills = [], fiscal = null }) {
    const { can } = useCan();
    function apply(params) {
        router.get(route('reports.cashup'), { ...filters, ...params }, { preserveState: true, replace: true });
    }
    const input = 'rounded-lg border border-slate-300 px-3 py-2 text-sm';
    const t = cashup.totals;
    const printUrl = route('reports.cashup.print', { date: filters.date, branch_id: filters.branch_id ?? '' });

    return (
        <ModuleLayout navConfig={navConfig} title="Daily Cash-up"
            breadcrumbs={[{ label: 'Reports', href: route('modules.show', 'reports') }, { label: 'Daily Cash-up' }]}>
            <Head title="Daily Cash-up" />

            <div className="space-y-6">
                <div className="flex flex-wrap items-center gap-3">
                    <input type="date" aria-label="Cash-up date" value={filters.date} onChange={(e) => apply({ date: e.target.value })} className={input} />
                    <Select aria-label="Branch" value={filters.branch_id ?? ''} onChange={(e) => apply({ branch_id: e.target.value })} className={input}>
                        {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                    </Select>
                    <a href={printUrl} target="_blank" rel="noreferrer"
                        className="ml-auto inline-flex items-center gap-2 rounded-lg bg-orange-700 px-4 py-2 text-sm font-semibold text-white hover:bg-orange-800">
                        <Printer className="w-4 h-4" /> Print cash-up
                    </a>
                </div>

                {can('finance.takings.index') && <NextStep main={{ label: 'Count and bank the takings', href: route('finance.takings.index', { branch_id: filters.branch_id }) }}>the till should have <MoneyDisplay amount={inTill} className="font-semibold" />{foreignTills.map((f) => <span key={f.id}> and <MoneyDisplay amount={f.amount} currency={f.symbol} className="font-semibold" /></span>)} in it now.</NextStep>}

                {fiscal && <FiscalDay fiscal={fiscal} branch={filters.branch_id} can={can} />}

                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <StatTile label="Banked (cash+card+eft)" value={t.banked} money />
                    <StatTile label="Cash taken" value={t.cash} money />
                    <StatTile label="On account (credit)" value={t.credit} money />
                    <StatTile label="Change given" value={t.change_given} money />
                </div>

                {cashup.by_way.length > 0 && (
                    <div className="rounded-xl border border-slate-100 bg-white overflow-hidden">
                        <div className="px-4 py-3 border-b border-slate-100 text-sm font-semibold text-slate-700">Other ways to pay (part of the totals)</div>
                        <table className="w-full text-sm">
                            <thead><tr className="text-left"><th className="px-4 py-2">Way to pay</th><th className="px-2 py-2 text-right">Taken</th><th className="px-2 py-2 text-right">Worth</th><th className="px-4 py-2 text-right">Payments</th></tr></thead>
                            <tbody className="divide-y divide-slate-50">
                                {cashup.by_way.map((w) => <tr key={w.id}><td className="px-4 py-2 text-slate-700">{w.name}</td><td className="px-2 py-2 text-right font-medium"><MoneyDisplay amount={w.taken} currency={w.symbol} /></td><td className="px-2 py-2 text-right"><MoneyDisplay amount={w.worth} /></td><td className="px-4 py-2 text-right tabular-nums">{w.count}</td></tr>)}
                            </tbody>
                        </table>
                    </div>
                )}

                {cashup.shifts.length > 0 && (
                    <div className="rounded-xl border border-slate-200 bg-white p-5">
                        <h2 className="mb-3 text-lg font-semibold text-slate-900">Shifts</h2>
                        <div className="overflow-x-auto"><FindRows><table className="w-full text-base">
                            <thead><tr className="border-b border-slate-300 text-left"><th className="py-2 pr-4">Cashier</th><th className="px-4 py-2">From, to</th><th className="px-4 py-2 text-right">Began with</th><th className="px-4 py-2 text-right">Should be</th><th className="px-4 py-2 text-right">Counted</th><th className="py-2 pl-4 text-right">Difference</th></tr></thead>
                            <tbody className="divide-y divide-slate-200">{cashup.shifts.map((s) => <tr key={s.id}><td className="py-2 pr-4">{can('finance.shifts.correct') ? <Link href={route('finance.shifts.show', s.id)} className="font-medium text-orange-800 underline underline-offset-2">{s.cashier}</Link> : s.cashier}</td><td className="px-4">{s.opened}, {s.closed ?? 'still open'}</td><td className="px-4 text-right"><MoneyDisplay amount={s.began} /></td><td className="px-4 text-right">{s.expected === null ? '—' : <MoneyDisplay amount={s.expected} />}</td><td className="px-4 text-right">{s.counted === null ? '—' : <MoneyDisplay amount={s.counted} />}</td><td className="pl-4 text-right"><Over amount={s.over} /></td></tr>)}</tbody>
                        </table></FindRows></div>
                    </div>
                )}

                <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <div className="rounded-xl border border-slate-100 bg-white overflow-hidden">
                        <div className="px-4 py-3 border-b border-slate-100 text-sm font-semibold text-slate-700">By payment method</div>
                        <table className="w-full text-sm">
                            <thead><tr className="text-left text-xs uppercase tracking-wider text-slate-600 border-b border-slate-100">
                                <th className="px-4 py-2">Method</th><th className="px-2 py-2 text-right">Sales</th><th className="px-2 py-2 text-right">Money received</th><th className="px-4 py-2 text-right">Total</th><th className="px-3 py-2 text-right">Txns</th>
                            </tr></thead>
                            <tbody className="divide-y divide-slate-50">
                                {cashup.by_method.map((m) => (
                                    <tr key={m.method}>
                                        <td className="px-4 py-2 capitalize text-slate-700">{m.method}{m.method === 'account' && <span className="text-xs text-slate-600"> (credit)</span>}</td>
                                        <td className="px-2 py-2 text-right tabular-nums text-slate-500">{money(m.sales)}</td>
                                        <td className="px-2 py-2 text-right tabular-nums text-slate-500">{money(m.receipts)}</td>
                                        <td className="px-4 py-2 text-right tabular-nums font-medium">{money(m.total)}</td>
                                        <td className="px-3 py-2 text-right tabular-nums text-slate-600">{m.count}</td>
                                    </tr>
                                ))}
                                <tr className="border-t-2 border-slate-200 font-semibold">
                                    <td className="px-4 py-2">Grand total</td>
                                    <td /><td />
                                    <td className="px-4 py-2 text-right tabular-nums"><MoneyDisplay amount={t.grand_total} /></td>
                                    <td className="px-3 py-2 text-right tabular-nums text-slate-600">{t.invoice_count + t.receipt_count}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div className="rounded-xl border border-slate-100 bg-white overflow-hidden">
                        <div className="px-4 py-3 border-b border-slate-100 text-sm font-semibold text-slate-700">By cashier</div>
                        {cashup.by_cashier.length === 0 ? (
                            <div className="py-10 text-center text-sm text-slate-600"><Banknote className="w-8 h-8 mx-auto mb-2 text-slate-500" />No takings on this day.</div>
                        ) : (
                            <FindRows><table className="w-full text-sm">
                                <thead><tr className="text-left text-xs uppercase tracking-wider text-slate-600 border-b border-slate-100">
                                    <th className="px-4 py-2">Cashier</th><th className="px-2 py-2 text-right">Cash</th><th className="px-2 py-2 text-right">Card</th><th className="px-2 py-2 text-right">EFT</th><th className="px-2 py-2 text-right">Account</th><th className="px-4 py-2 text-right">Total</th>
                                </tr></thead>
                                <tbody className="divide-y divide-slate-50">
                                    {cashup.by_cashier.map((c, i) => (
                                        <tr key={i}>
                                            <td className="px-4 py-2"><EntityLink type="user" id={c.user_id} label={c.cashier} /></td>
                                            <td className="px-2 py-2 text-right tabular-nums text-slate-500">{money(c.cash)}</td>
                                            <td className="px-2 py-2 text-right tabular-nums text-slate-500">{money(c.card)}</td>
                                            <td className="px-2 py-2 text-right tabular-nums text-slate-500">{money(c.eft)}</td>
                                            <td className="px-2 py-2 text-right tabular-nums text-slate-500">{money(c.account)}</td>
                                            <td className="px-4 py-2 text-right tabular-nums font-medium">{money(c.total)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table></FindRows>
                        )}
                    </div>
                </div>
            </div>
        </ModuleLayout>
    );
}
