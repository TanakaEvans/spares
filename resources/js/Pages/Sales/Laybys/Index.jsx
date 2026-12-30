import { Head, Link } from '@inertiajs/react';
import { CalendarClock, PackageCheck, Plus } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/sales';
import DataTable from '@/Components/DataTable';
import ListToolbar from '@/Components/ListToolbar';
import MoneyDisplay from '@/Components/MoneyDisplay';
import LaybyStatus from '@/Components/Sales/LaybyStatus';
import EntityLink from '@/Components/EntityLink';
import StatChips from '@/Components/StatChips';
import { money } from '@/Components/Pos/posMath';
import { useCan } from '@/lib/can';
import { useListFilter } from '@/lib/listFilters';

const STATUS_PILLS = [
    { key: '', label: 'All' },
    { key: 'active', label: 'Paying off' },
    { key: 'ready', label: 'Ready to collect' },
    { key: 'completed', label: 'Collected' },
    { key: 'cancelled', label: 'Cancelled' },
];

export default function LaybysIndex({ laybys, stats, filters }) {
    const { can } = useCan();
    const filter = useListFilter('sales.laybys.index', filters ?? {});
    const progress = (l) => Math.min(100, Math.round((l.deposit_paid / l.total) * 100));

    return (
        <ModuleLayout navConfig={navConfig} title="Lay-bys" breadcrumbs={[{ label: 'Sell', href: route('modules.show', 'sales') }, { label: 'Lay-bys' }]}>
            <Head title="Lay-bys" />
            <div className="space-y-4">
                <StatChips items={[
                    { label: 'Active lay-bys', value: stats.active, icon: CalendarClock },
                    { label: 'Ready to collect', value: stats.ready, icon: PackageCheck },
                    { label: 'Still to be paid', value: `${money(stats.outstanding)}`, tone: stats.outstanding > 0 ? 'amber' : 'slate' },
                ]} />

                <ListToolbar
                    filters={filters ?? {}}
                    onFilter={filter}
                    searchPlaceholder="Lay-by number or customer…"
                    searchClass="w-72"
                    dateRange
                    exportRoute="sales.laybys.export"
                >
                    <div className="flex max-w-full flex-wrap items-center gap-1 rounded-lg border border-slate-200 bg-white p-1" role="tablist" aria-label="Status filter">
                        {STATUS_PILLS.map((s) => (
                            <button key={s.key} role="tab" aria-selected={(filters?.status ?? '') === s.key} onClick={() => filter({ status: s.key })}
                                className={`rounded-md px-3 py-1.5 text-sm font-medium transition ${(filters?.status ?? '') === s.key ? 'bg-orange-700 text-white' : 'text-slate-600 hover:bg-slate-100'}`}>
                                {s.label}
                            </button>
                        ))}
                    </div>
                    {can('sales.laybys.create') && <Link href={route('sales.laybys.create')} className="inline-flex items-center gap-2 rounded-lg bg-orange-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-orange-800"><Plus className="h-4 w-4" />New lay-by</Link>}
                </ListToolbar>

                <DataTable
                    columns={[
                        { key: 'layby_number', label: 'Lay-by', sortable: 'layby_number', render: (l) => (
                            <Link href={route('sales.laybys.show', l.id)} className="font-mono font-semibold text-slate-800 hover:text-orange-600 hover:underline underline-offset-2 decoration-orange-300">{l.layby_number}</Link>
                        ) },
                        { key: 'customer', label: 'Customer', render: (l) => <EntityLink type="customer" id={l.customer_id} label={l.customer} /> },
                        { key: 'paid', label: 'Paid', render: (l) => (
                            <div className="flex items-center gap-2">
                                <div className="h-1.5 w-20 rounded-full bg-slate-100 overflow-hidden">
                                    <div className="h-full rounded-full bg-emerald-500" style={{ width: `${progress(l)}%` }} />
                                </div>
                                <span className="text-xs tabular-nums text-slate-600">{progress(l)}%</span>
                            </div>
                        ) },
                        { key: 'balance', label: 'Balance', align: 'right', render: (l) => <MoneyDisplay amount={l.balance} /> },
                        { key: 'status', label: 'Status', sortable: 'status', render: (l) => <LaybyStatus layby={l} /> },
                    ]}
                    rows={laybys.data}
                    pagination={laybys}
                    sorting={{ filters: filters ?? {}, onFilter: filter }}
                    rowHref={(l) => route('sales.laybys.show', l.id)}
                    emptyTitle="No lay-bys yet"
                    emptyMessage="A customer pays a deposit now and the balance over time — goods leave when paid in full."
                    emptyIcon={CalendarClock}
                />
            </div>
        </ModuleLayout>
    );
}
