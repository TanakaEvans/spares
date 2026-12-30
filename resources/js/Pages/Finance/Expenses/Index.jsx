import { Link } from '@inertiajs/react';
import { Paperclip, Plus, Receipt } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import DataTable from '@/Components/DataTable';
import EntityLink from '@/Components/EntityLink';
import ListToolbar from '@/Components/ListToolbar';
import MoneyDisplay from '@/Components/MoneyDisplay';
import StatusBadge from '@/Components/StatusBadge';
import { Pills, crumbs, day, navConfig, primary } from '@/Components/MoneyPages';
import Select from '@/Components/Select';
import { useListFilter } from '@/lib/listFilters';
import { useCan } from '@/lib/can';

export const STATUS = { paid: 'paid', unpaid: 'still to pay', settled: 'paid', cancelled: 'cancelled' };

export default function ExpensesIndex({ expenses, kinds, places, stats, filters }) {
    const { can } = useCan();
    const filter = useListFilter('finance.expenses.index', filters);
    return (
        <ModuleLayout navConfig={navConfig} title="Expenses" breadcrumbs={crumbs({ label: 'Expenses' })}>
            <div className="space-y-5">
                <div className="flex flex-wrap items-end gap-x-8 gap-y-3">
                    <p className="text-base text-slate-700">This month<span className="block text-3xl font-bold text-slate-900"><MoneyDisplay amount={stats.month} decimals={0} /></span></p>
                    <p className="text-base text-slate-700">Still to pay<span className="block text-3xl font-bold text-slate-900"><MoneyDisplay amount={stats.unpaid} decimals={0} /></span></p>
                    {can('finance.expenses.create') && <Link href={route('finance.expenses.create')} className={`${primary} ml-auto`}><Plus className="h-5 w-5" />Record an expense</Link>}
                </div>
                <Pills label="Paid from" items={[['', 'All'], ...Object.entries(places)]} value={filters.from} onPick={(from) => filter({ from, page: '' })} />
                <ListToolbar filters={filters} onFilter={filter} dateRange searchPlaceholder="Number, name or note…" exportRoute="finance.expenses.export">
                    <Select aria-label="What for" value={filters.kind ?? ''} onChange={(e) => filter({ kind: e.target.value })} className="min-h-11 rounded-lg border border-slate-300 px-3 text-base"><option value="">Everything</option>{kinds.map((k) => <option key={k.id} value={k.id}>{k.label}</option>)}</Select>
                </ListToolbar>
                <DataTable sorting={{ filters, onFilter: filter }} rows={expenses.data} pagination={expenses} rowHref={(r) => route('finance.expenses.show', r.id)} emptyTitle="No expenses here" emptyIcon={Receipt}
                    columns={[
                        { key: 'date', label: 'Date', sortable: 'expense_date', render: (r) => day(r.date) },
                        { key: 'kind', label: 'For', render: (r) => <><EntityLink type="expense" id={r.id} label={r.kind} className="font-semibold" />{r.has_slip && <Paperclip className="ml-1 inline h-4 w-4 text-slate-500" aria-label="Has a slip" />}<span className="block text-sm text-slate-600">{r.expense_number}</span></> },
                        { key: 'payee', label: 'Paid to', render: (r) => (r.supplier_id ? <EntityLink type="supplier" id={r.supplier_id} label={r.payee} /> : r.payee ?? '—') },
                        { key: 'from', label: 'From', render: (r) => r.from },
                        { key: 'status', label: '', render: (r) => r.status !== 'paid' && <StatusBadge status={r.status} label={STATUS[r.status]} /> },
                        { key: 'total', label: 'Amount', align: 'right', sortable: 'total', render: (r) => <MoneyDisplay amount={r.total} className={r.status === 'cancelled' ? 'text-slate-500 line-through' : 'font-semibold'} /> },
                    ]} />
            </div>
        </ModuleLayout>
    );
}
