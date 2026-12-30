import { router } from '@inertiajs/react';
import { Percent } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/reports';
import EmptyState from '@/Components/EmptyState';
import EntityLink from '@/Components/EntityLink';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { quiet } from '@/Components/MyBusiness';
import FindRows from '@/Components/FindRows';

export default function FranchiseFees({ rows, from, to }) {
    const go = (more) => router.get(route('reports.franchise-fees'), { from, to, ...more }, { preserveState: true, replace: true });
    const input = 'min-h-11 rounded-lg border border-slate-300 bg-white px-3 text-base';
    const cell = 'px-4 py-2.5 text-right tabular-nums';
    return (
        <ModuleLayout navConfig={navConfig} title="Franchise fees" breadcrumbs={[{ label: 'Reports', href: route('modules.show', 'reports') }, { label: 'Franchise fees' }]}
            actions={rows.length > 0 && <a href={route('reports.franchise-fees.export', { from, to })} className={quiet}>Download for Excel</a>}>
            <div className="max-w-4xl space-y-5">
                <div className="flex flex-wrap items-center gap-3 text-base"><label className="flex items-center gap-2">From <input type="date" value={from} max={to} onChange={(e) => e.target.value && go({ from: e.target.value })} className={input} /></label><label className="flex items-center gap-2">to <input type="date" value={to} min={from} onChange={(e) => e.target.value && go({ to: e.target.value })} className={input} /></label></div>
                {rows.length === 0 ? <EmptyState icon={Percent} title="No branch pays a fee" message="Open the page of a branch and fill in its franchise fee under Head office." /> : (
                    <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white"><FindRows><table className="w-full text-base">
                        <thead><tr className="border-b border-slate-200 bg-slate-50"><th scope="col" className="px-4 py-2.5 text-left">Branch</th><th scope="col" className={cell}>Sales without VAT</th><th scope="col" className={cell}>Fee</th><th scope="col" className={cell}>To pay</th></tr></thead>
                        <tbody className="divide-y divide-slate-200">{rows.map((r) => <tr key={r.id}><td className="px-4 py-2.5"><EntityLink type="branch" id={r.id} label={r.name} /></td><td className={cell}><MoneyDisplay amount={r.sales} /></td><td className={cell}>{r.percent}%</td><td className={cell}><MoneyDisplay amount={r.fee} /></td></tr>)}</tbody>
                        <tfoot><tr className="border-t-2 border-slate-300 font-bold"><td className="px-4 py-3">Together</td><td className={cell}><MoneyDisplay amount={rows.reduce((n, r) => n + r.sales, 0)} /></td><td /><td className={cell}><MoneyDisplay amount={rows.reduce((n, r) => n + r.fee, 0)} /></td></tr></tfoot>
                    </table></FindRows></div>
                )}
            </div>
        </ModuleLayout>
    );
}
