import { today } from '@/lib/local';
import { router } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import DataTable from '@/Components/DataTable';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { More, crumbs, navConfig } from '@/Components/MoneyPages';
import { useCan } from '@/lib/can';

export default function WhereItWent({ rows, totals, month, names, from, to }) {
    const { can } = useCan();
    const amount = (key) => (r) => (r.total ? <MoneyDisplay amount={totals[key]} className="font-bold" /> : <MoneyDisplay amount={r[key]} />);
    return (
        <ModuleLayout navConfig={navConfig} title="Where the money went" breadcrumbs={crumbs({ label: 'Where the money went' })}>
            <div className="max-w-5xl space-y-5">
                <div className="flex flex-wrap items-center gap-4"><input type="month" aria-label="Month" value={month} max={today().slice(0, 7)} onChange={(e) => e.target.value && router.get(route('finance.reports.expenses'), { month: e.target.value }, { preserveState: true })} className="min-h-11 rounded-lg border border-slate-300 px-3 text-base" />
                    <span className="ml-auto flex gap-3 text-base">Download: {['csv', 'pdf'].map((f) => <a key={f} href={route('finance.reports.expenses', { month, format: f })} className="font-medium text-orange-800 underline">{f.toUpperCase()}</a>)}</span></div>
                <DataTable rows={rows.length ? [...rows, { id: 'total', total: true, label: 'Together' }] : []} emptyTitle="No expenses in these months"
                    columns={[
                        { key: 'label', label: 'For', render: (r) => <span className={r.total ? 'font-bold' : 'font-medium'}>{r.label}</span> },
                        { key: 'month', label: names.month, align: 'right', render: amount('month') }, { key: 'before', label: names.before, align: 'right', render: amount('before') }, { key: 'year', label: names.year, align: 'right', render: amount('year') },
                        { key: 'slips', label: '', align: 'right', render: (r) => !r.total && r.slips > 0 && can('finance.expenses.index') && <More href={route('finance.expenses.index', { kind: r.id, date_from: from, date_to: to })}>{r.slips === 1 ? 'See it' : `See all ${r.slips}`}</More> },
                    ]} />
                <p className="text-base text-slate-600">Amounts are before VAT, the same as in Profit and loss. Buying stock is not an expense until the part is sold.</p>
            </div>
        </ModuleLayout>
    );
}
