import { Head, router } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/reports';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { StatTile } from '@/Components/Charts';
import EntityLink from '@/Components/EntityLink';
import ClockFigures from '@/Components/Workshop/ClockFigures';
import { Card } from '@/Components/MyBusiness';
import FindRows from '@/Components/FindRows';

export default function WorkshopReport({ productivity, profitability, clock = null, targets = null, brought = null, countsFor, branches, filters }) {
    function apply(params) {
        router.get(route('reports.workshop.index'), { ...filters, ...params }, { preserveState: true, replace: true });
    }
    const input = 'rounded-lg border border-slate-300 px-3 py-2 text-sm';

    return (
        <ModuleLayout navConfig={navConfig} title="Workshop Reports"
            breadcrumbs={[{ label: 'Reports', href: route('modules.show', 'reports') }, { label: 'Workshop' }]}>
            <Head title="Workshop Reports" />

            <div className="space-y-6">
                <div className="flex flex-wrap items-center gap-3">
                    <label className="text-sm text-slate-500">From</label>
                    <input type="date" value={filters.from} onChange={(e) => apply({ from: e.target.value })} className={input} />
                    <label className="text-sm text-slate-500">to</label>
                    <input type="date" value={filters.to} onChange={(e) => apply({ to: e.target.value })} className={input} />
                </div>

                <div className="grid grid-cols-2 md:grid-cols-5 gap-3">
                    <StatTile label="Jobs opened" value={productivity.opened} />
                    <StatTile label="Completed" value={productivity.completed} />
                    <StatTile label="Invoiced" value={productivity.invoiced} tone="emerald" />
                    <StatTile label="Revenue" value={productivity.revenue} money />
                    <StatTile label="Avg. job value" value={productivity.avg_job_value} money />
                </div>

                {clock && <Card title="Time of the mechanics"><ClockFigures rows={clock} label="Mechanic" first={(r) => <EntityLink type="technician" id={r.id} label={r.name} />} /></Card>}

                {targets && (
                    <Card title="What the mechanics earn on top">
                        {targets.length === 0 ? <p className="text-base text-slate-800">No hours were sold in these days.</p> : (
                            <FindRows><table className="w-full text-base">
                                <thead><tr className="text-left"><th className="py-2">Mechanic</th><th className="px-2 py-2 text-right">Hours sold</th><th className="px-2 py-2 text-right">Labour sold</th><th className="px-2 py-2 text-right">Cars that came back</th><th className="py-2 text-right">Earns</th></tr></thead>
                                <tbody>{targets.map((t) => <tr key={t.id}><td className="py-2"><EntityLink type="technician" id={t.id} label={t.name} /></td><td className="px-2 py-2 text-right tabular-nums">{t.hours}</td><td className="px-2 py-2 text-right tabular-nums"><MoneyDisplay amount={t.labour} /></td><td className="px-2 py-2 text-right tabular-nums">{t.comebacks}</td><td className="py-2 text-right font-semibold tabular-nums"><MoneyDisplay amount={t.earns} /></td></tr>)}</tbody>
                            </table></FindRows>
                        )}
                        <p className="mt-2 text-sm text-slate-700">Worked out month by month from finished jobs, so choose whole months. Free work, warranty and outside work do not count. Nothing is paid by itself.</p>
                    </Card>
                )}
                {brought?.length > 0 && (
                    <Card title="What the follow-ups brought">
                        <FindRows><table className="w-full text-base">
                            <thead><tr className="text-left"><th className="py-2">Why we asked</th><th className="px-2 py-2 text-right">Cars asked about</th><th className="px-2 py-2 text-right">Came</th><th className="py-2 text-right">They paid</th></tr></thead>
                            <tbody>{brought.map((b) => <tr key={b.kind}><td className="py-2">{b.kind}</td><td className="px-2 py-2 text-right tabular-nums">{b.asked}</td><td className="px-2 py-2 text-right tabular-nums">{b.came}</td><td className="py-2 text-right tabular-nums"><MoneyDisplay amount={b.value} /></td></tr>)}</tbody>
                        </table></FindRows>
                        <p className="mt-2 text-sm text-slate-700">A car counts when it came within {countsFor} days after you asked. Some would have come anyway.</p>
                    </Card>
                )}

                <div className="rounded-xl border border-slate-100 bg-white overflow-hidden">
                    <div className="px-4 py-2.5 border-b border-slate-100"><h2 className="text-base font-semibold text-slate-900">Job profitability</h2></div>
                    <FindRows><table className="w-full text-sm">
                        <thead><tr className="text-left text-xs text-slate-600 border-b border-slate-100"><th className="px-4 py-2">Job</th><th className="px-2 py-2">Customer</th><th className="px-2 py-2">Mechanic</th><th className="px-2 py-2">Invoice</th><th className="px-2 py-2 text-right">Cost</th><th className="px-2 py-2 text-right">Billed</th><th className="px-4 py-2 text-right">Margin</th></tr></thead>
                        <tbody className="divide-y divide-slate-50">
                            {profitability.length === 0 ? <tr><td colSpan={7} className="px-4 py-8 text-center text-slate-600">No invoiced jobs in range.</td></tr> : profitability.map((j, i) => (
                                <tr key={j.job_id ?? i} className="hover:bg-slate-50">
                                    <td className="px-4 py-2"><EntityLink type="job" id={j.job_id} label={j.job_number} mono className="font-semibold" /></td>
                                    <td className="px-2 py-2"><EntityLink type="customer" id={j.customer_id} label={j.customer} /></td>
                                    <td className="px-2 py-2"><EntityLink type="technician" id={j.technician_id} label={j.technician ?? '—'} muted /></td>
                                    <td className="px-2 py-2"><EntityLink type="invoice" id={j.invoice_id} label={j.invoice_number ?? '—'} mono muted /></td>
                                    <td className="px-2 py-2 text-right tabular-nums text-slate-500"><MoneyDisplay amount={j.cost} /></td>
                                    <td className="px-2 py-2 text-right tabular-nums text-slate-700"><MoneyDisplay amount={j.billed} /></td>
                                    <td className={`px-4 py-2 text-right tabular-nums font-medium ${j.margin_pct >= 30 ? 'text-emerald-600' : j.margin_pct >= 0 ? 'text-amber-600' : 'text-red-600'}`}>{j.margin_pct}%</td>
                                </tr>
                            ))}
                        </tbody>
                    </table></FindRows>
                </div>
            </div>
        </ModuleLayout>
    );
}
