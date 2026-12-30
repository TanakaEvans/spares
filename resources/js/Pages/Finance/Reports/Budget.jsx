import { Link } from '@inertiajs/react';
import { Download, Target } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import EmptyState from '@/Components/EmptyState';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { FromTo } from '@/Components/BooksParts';
import { crumbs, navConfig, primary, quiet } from '@/Components/MoneyPages';
import FindRows from '@/Components/FindRows';
import { useCan } from '@/lib/can';

export default function BudgetReport({ name, whole, rows, filters, manyBranches }) {
    const { can } = useCan();
    const cell = 'px-4 py-2 text-right tabular-nums';
    const part = (type, title) => {
        const mine = rows.filter((r) => r.type === type);
        const all = (k) => mine.reduce((n, r) => n + r[k], 0);
        return (<>
            <tr className="bg-slate-50"><th colSpan={4} className="px-4 py-2 text-left font-semibold text-slate-900">{title}</th></tr>
            {mine.map((r) => <tr key={r.id}><td className="px-4 py-2">{can('finance.gl.index') ? <Link href={route('finance.gl.index', { account: r.code, ...filters })} className="text-orange-800 hover:underline">{r.name}</Link> : r.name}</td>
                <td className={cell}><MoneyDisplay amount={r.budget} decimals={0} /></td><td className={cell}><MoneyDisplay amount={r.real} decimals={0} /></td>
                <td className={`${cell} ${r.over ? 'font-semibold text-red-700' : ''}`}><MoneyDisplay amount={r.difference} decimals={0} />{r.over && <span className="block text-sm">{type === 'expense' ? 'over' : 'under'}</span>}</td></tr>)}
            <tr className="border-t-2 border-slate-300 font-bold text-slate-900"><td className="px-4 py-2">{title} together</td>{['budget', 'real', 'difference'].map((k) => <td key={k} className={cell}><MoneyDisplay amount={all(k)} decimals={0} /></td>)}</tr>
        </>);
    };
    return (
        <ModuleLayout navConfig={navConfig} title="Budget and real" breadcrumbs={crumbs({ label: 'Budget and real' })}>
            <div className="max-w-5xl space-y-5">
                <div className="flex flex-wrap items-center gap-4"><FromTo filters={filters} to="finance.reports.budget" />{name && ['csv', 'pdf'].map((f) => <a key={f} href={route('finance.reports.budget', { ...filters, format: f })} className={quiet}><Download className="h-4 w-4" />{f === 'csv' ? 'Excel' : 'PDF'}</a>)}</div>
                {!name ? <EmptyState icon={Target} title="There is no budget for this year yet" action={can('finance.budgets.index') && <Link href={route('finance.budgets.index')} className={primary}>Make a budget</Link>} /> : (<>
                    <p className="text-base text-slate-700">Budget in use: <b className="font-semibold text-slate-900">{name}</b>{manyBranches && (whole ? ', for the whole business' : ', for this branch')}. A part of a month counts by its days.</p>
                    <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white"><FindRows pages={false}><table className="w-full text-base text-slate-800">
                        <thead><tr className="border-b border-slate-300 text-slate-900"><th className="px-4 py-3" />{['Budget', 'Real', 'Difference'].map((h) => <th key={h} className={`${cell} font-semibold`}>{h}</th>)}</tr></thead>
                        <tbody className="divide-y divide-slate-100">{part('revenue', 'Income')}{part('expense', 'Costs')}</tbody></table></FindRows></div></>)}
            </div>
        </ModuleLayout>
    );
}
