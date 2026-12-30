import { Head, router } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/finance';
import MoneyDisplay from '@/Components/MoneyDisplay';
import EntityLink from '@/Components/EntityLink';
import Select from '@/Components/Select';
import FindRows from '@/Components/FindRows';
import { place } from '@/lib/local';

export default function GlIndex({ accounts, account, movements, filters }) {
    function apply(params) {
        router.get(route('finance.gl.index'), { ...filters, ...params }, { preserveState: true, replace: true });
    }

    const input = 'rounded-lg border border-slate-300 px-3 py-2 text-sm';

    return (
        <ModuleLayout
            navConfig={navConfig}
            title="Ledger enquiry"
            breadcrumbs={[{ label: 'Money', href: route('modules.show', 'finance') }, { label: 'Ledger enquiry' }]}
        >
            <Head title="Ledger enquiry" />

            <div className="space-y-4">
                <div className="flex flex-wrap items-center gap-3">
                    <Select aria-label="Account" value={filters.account_id ?? ''} onChange={(e) => apply({ account_id: e.target.value })} className={`${input} w-80`}>
                        {accounts.map((a) => <option key={a.id} value={a.id}>{a.account_code} — {a.name}</option>)}
                    </Select>
                    <input type="date" aria-label="From" value={filters.from} onChange={(e) => apply({ from: e.target.value })} className={input} />
                    <input type="date" aria-label="To" value={filters.to} onChange={(e) => apply({ to: e.target.value })} className={input} />
                </div>

                {account && (
                    <div className="rounded-xl border border-slate-100 bg-white overflow-hidden">
                        <div className="flex items-center justify-between px-4 py-3 border-b border-slate-100">
                            <div>
                                <span className="font-mono text-slate-600">{account.account_code}</span>
                                <span className="ml-2 font-semibold text-slate-800">{account.name}</span>
                            </div>
                            <div className="text-sm text-slate-500">
                                Opening <span className="tabular-nums font-medium text-slate-700"><MoneyDisplay amount={movements.opening} /></span>
                                <span className="mx-2 text-slate-500">·</span>
                                Closing <span className="tabular-nums font-semibold text-slate-900"><MoneyDisplay amount={movements.closing} /></span>
                            </div>
                        </div>
                        <FindRows><table className="w-full text-sm">
                            <thead>
                                <tr className="text-left text-xs text-slate-600 border-b border-slate-100">
                                    <th className="px-4 py-2">Date</th>
                                    <th className="px-2 py-2">Journal</th>
                                    <th className="px-2 py-2">Source</th>
                                    <th className="px-2 py-2">Description</th>
                                    <th className="px-2 py-2 text-right">Debit</th>
                                    <th className="px-2 py-2 text-right">Credit</th>
                                    <th className="px-4 py-2 text-right">Balance</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-50">
                                {movements.before !== null && movements.before !== undefined && (
                                    <tr className="bg-amber-50 text-amber-900"><td colSpan={6} className="px-4 py-2">Only the last {movements.rows.length.toLocaleString(place())} lines are shown. Choose a shorter period to see earlier ones.</td>
                                        <td className="px-4 py-2 text-right font-medium"><MoneyDisplay amount={movements.before} /></td></tr>
                                )}
                                {movements.rows.length === 0 ? (
                                    <tr><td colSpan={7} className="px-4 py-8 text-center text-slate-600">No movements in this range.</td></tr>
                                ) : movements.rows.map((r, i) => (
                                    <tr key={i} className="hover:bg-slate-50">
                                        <td className="px-4 py-2 tabular-nums text-slate-500">{r.date}</td>
                                        <td className="px-2 py-2"><EntityLink type="journal" id={r.journal_id} label={r.journal_number} mono muted /></td>
                                        <td className="px-2 py-2">{r.source ? <EntityLink type={r.source.type} id={r.source.id} label={r.source.label} mono /> : <span className="text-slate-500">—</span>}</td>
                                        <td className="px-2 py-2 text-slate-600">{r.description}{r.reference && <span className="text-slate-600"> · {r.reference}</span>}</td>
                                        <td className="px-2 py-2 text-right tabular-nums text-slate-600">{r.debit > 0 ? r.debit.toFixed(2) : ''}</td>
                                        <td className="px-2 py-2 text-right tabular-nums text-slate-600">{r.credit > 0 ? r.credit.toFixed(2) : ''}</td>
                                        <td className="px-4 py-2 text-right tabular-nums font-medium text-slate-800">{r.balance.toFixed(2)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table></FindRows>
                    </div>
                )}
            </div>
        </ModuleLayout>
    );
}
