import { Head, Link } from '@inertiajs/react';
import { PackageCheck, TriangleAlert } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/purchasing';
import DataTable from '@/Components/DataTable';
import MoneyDisplay from '@/Components/MoneyDisplay';
import ListToolbar from '@/Components/ListToolbar';
import StatusBadge from '@/Components/StatusBadge';
import StatChips from '@/Components/StatChips';
import EntityLink from '@/Components/EntityLink';
import { money } from '@/Components/Pos/posMath';
import { useListFilter } from '@/lib/listFilters';
import { useCan } from '@/lib/can';

const PILLS = [
    { key: '', label: 'All' },
    { key: 'posted', label: 'Done' },
    { key: 'draft', label: 'Saved for later' },
];

export default function GrnsIndex({ grns, awaiting, stats, filters }) {
    const filter = useListFilter('purchasing.grns.index', filters);
    const { can } = useCan();

    return (
        <ModuleLayout
            navConfig={navConfig}
            title="Receive goods"
            breadcrumbs={[
                { label: 'Purchasing', href: route('modules.show', 'purchasing') },
                { label: 'Receive goods' },
            ]}
        >
            <Head title="Receive goods" />

            <div className="space-y-4">
                <StatChips
                    items={[
                        { label: 'Orders awaiting delivery', value: stats.awaiting, tone: stats.awaiting > 0 ? 'amber' : 'emerald' },
                        { label: 'Received today', value: stats.today_count },
                        { label: "Today's value", value: `${money(stats.today_value)}` },
                    ]}
                />

                {awaiting.length > 0 && (
                    <div className="bg-white rounded-xl shadow-sm border border-slate-100 p-5">
                        <h2 className="text-base font-semibold text-slate-900 mb-3">
                            Orders awaiting delivery ({awaiting.length})
                        </h2>
                        <div className="flex flex-wrap gap-2">
                            {awaiting.map((po) => (
                                <Link
                                    key={po.id}
                                    href={route('purchasing.grns.create', po.id)}
                                    className={`inline-flex items-center gap-2 rounded-lg border px-3 py-2 text-sm transition-colors ${
                                        po.is_overdue ? 'border-red-200 bg-red-50/50 hover:border-red-400' : 'border-slate-200 hover:border-orange-400 hover:bg-orange-50/50'
                                    }`}
                                >
                                    {po.is_overdue ? <TriangleAlert className="w-4 h-4 text-red-500" /> : <PackageCheck className="w-4 h-4 text-green-600" />}
                                    <span className="font-mono font-semibold text-slate-700">{po.po_number}</span>
                                    <span className="text-slate-600">{po.supplier}</span>
                                    {po.expected_date && <span className={`text-xs tabular-nums ${po.is_overdue ? 'text-red-600 font-medium' : 'text-slate-600'}`}>{po.expected_date}</span>}
                                    <StatusBadge status={po.status} />
                                </Link>
                            ))}
                        </div>
                    </div>
                )}

                <ListToolbar
                    filters={filters}
                    onFilter={filter}
                    searchPlaceholder="Goods received, order, delivery note or supplier…"
                    searchClass="w-72"
                    dateRange
                    exportRoute="purchasing.grns.export"
                >
                    <div className="flex max-w-full flex-wrap rounded-lg border border-slate-200 bg-white p-0.5" role="tablist">
                        {PILLS.map((p) => (
                            <button
                                key={p.key}
                                role="tab"
                                aria-selected={(filters.status ?? '') === p.key}
                                onClick={() => filter({ status: p.key })}
                                className={`px-3 py-1.5 text-sm font-medium rounded-md ${
                                    (filters.status ?? '') === p.key ? 'bg-orange-700 text-white' : 'text-slate-500 hover:bg-slate-50'
                                }`}
                            >
                                {p.label}
                            </button>
                        ))}
                    </div>
                </ListToolbar>

                <DataTable
                    columns={[
                        { key: 'grn_number', label: 'Received no', sortable: 'grn_number', render: (g) => <EntityLink type="grn" id={g.id} label={g.grn_number} mono className="font-semibold" /> },
                        { key: 'po_number', label: 'Order', render: (g) => <EntityLink type="purchase_order" id={g.po_id} label={g.po_number} mono /> },
                        { key: 'supplier', label: 'Supplier', render: (g) => <EntityLink type="supplier" id={g.supplier_id} label={g.supplier} /> },
                        { key: 'branch', label: 'Branch', render: (g) => <EntityLink type="branch" id={g.branch_id} label={g.branch} muted /> },
                        { key: 'received_date', label: 'Received', sortable: 'received_date', render: (g) => <span className="tabular-nums text-slate-500">{g.received_date}</span> },
                        { key: 'value', label: 'Value', align: 'right', render: (g) => <MoneyDisplay amount={g.value} /> },
                        { key: 'status', label: 'Status', sortable: 'status', render: (g) => <StatusBadge status={g.status} /> },
                    ]}
                    rows={grns.data}
                    pagination={grns}
                    sorting={{ filters, onFilter: filter }}
                    rowHref={(g) => route('purchasing.grns.show', g.id)}
                    emptyTitle="Nothing received yet"
                    emptyMessage="Goods are received against an order. Make the order first, send it to the supplier, then come back here when the goods arrive."
                    emptyAction={(
                        <div className="flex flex-wrap justify-center gap-3 text-sm font-semibold">
                            {can('purchasing.orders.index') && <Link href={route('purchasing.orders.index')} className="rounded-lg border border-slate-300 px-4 py-2.5 text-slate-800 hover:bg-slate-50">Go to orders</Link>}
                            {can('imports.index') && <Link href={route('imports.index')} className="rounded-lg border border-slate-300 px-4 py-2.5 text-slate-800 hover:bg-slate-50">Load opening stock from Excel</Link>}
                        </div>
                    )}
                />
            </div>
        </ModuleLayout>
    );
}
