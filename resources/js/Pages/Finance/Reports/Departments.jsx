import { Link } from '@inertiajs/react';
import { Network } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import EmptyState from '@/Components/EmptyState';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { FromTo } from '@/Components/BooksParts';
import { crumbs, navConfig } from '@/Components/MoneyPages';
import FindRows from '@/Components/FindRows';
import { useCan } from '@/lib/can';

export default function Departments({ columns, rows, filters }) {
    const { can } = useCan();
    const sum = (type, column) => rows.filter((r) => r.type === type).reduce((n, r) => n + (column === null ? r.total : r.amounts[column] ?? 0), 0);
    const cell = 'px-4 py-2 text-right tabular-nums';
    const Line = ({ label, of, strong }) => (
        <tr className={strong ? 'border-t-2 border-slate-300 font-bold text-slate-900' : ''}><td className="px-4 py-2">{label}</td>{[...columns, null].map((c) => <td key={c ?? 'all'} className={`${cell} ${of(c) < 0 ? 'text-red-700' : ''}`}><MoneyDisplay amount={of(c)} decimals={0} /></td>)}</tr>
    );
    const part = (type, title) => (<>
        <tr className="bg-slate-50"><th colSpan={columns.length + 2} className="px-4 py-2 text-left text-base font-semibold text-slate-900">{title}</th></tr>
        {rows.filter((r) => r.type === type).map((r) => <tr key={r.code}><td className="px-4 py-2">{can('finance.gl.index') ? <Link href={route('finance.gl.index', { account: r.code, ...filters })} className="text-orange-800 hover:underline">{r.name}</Link> : r.name}</td>
            {columns.map((c) => <td key={c} className={cell}>{r.amounts[c] ? <MoneyDisplay amount={r.amounts[c]} decimals={0} /> : '–'}</td>)}<td className={`${cell} font-semibold`}><MoneyDisplay amount={r.total} decimals={0} /></td></tr>)}
        <Line label={`${title} together`} of={(c) => sum(type, c)} strong />
    </>);
    return (
        <ModuleLayout navConfig={navConfig} title="By department" breadcrumbs={crumbs({ label: 'By department' })}>
            <div className="space-y-5">
                <FromTo filters={filters} to="finance.reports.departments" />
                {rows.length === 0 ? <EmptyState icon={Network} title="Nothing in the books for these days" /> : (
                    <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                        <FindRows pages={false}><table className="w-full text-base text-slate-800">
                            <thead><tr className="border-b border-slate-300 text-slate-900"><th className="px-4 py-3" />{columns.map((c) => <th key={c} className={`${cell} font-semibold`}>{c || 'No department'}</th>)}<th className={`${cell} font-semibold`}>Together</th></tr></thead>
                            <tbody className="divide-y divide-slate-100">{part('revenue', 'Income')}{part('expense', 'Costs')}<Line label="Result" of={(c) => sum('revenue', c) - sum('expense', c)} strong /></tbody>
                        </table></FindRows>
                    </div>)}
                {can('admin.departments.index') && <p className="text-base text-slate-700">Set on each <Link href={route('admin.departments.index')} className="font-medium text-orange-800 underline underline-offset-2">department</Link> whether it is the counter or the workshop. Then its sales and costs come here by themselves.</p>}
            </div>
        </ModuleLayout>
    );
}
