import { Head, Link } from '@inertiajs/react';
import { ClipboardList, PackageCheck, Plus } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/sales';
import DataTable from '@/Components/DataTable';
import MoneyDisplay from '@/Components/MoneyDisplay';
import ListToolbar from '@/Components/ListToolbar';
import StatusBadge from '@/Components/StatusBadge';
import EntityLink from '@/Components/EntityLink';
import StatChips from '@/Components/StatChips';
import { money } from '@/Components/Pos/posMath';
import { useCan } from '@/lib/can';
import { useListFilter } from '@/lib/listFilters';

const STATUSES = [
    { key: '', label: 'All' },
    { key: 'to_confirm', label: 'Ordered online, to answer', online: true },
    { key: 'confirmed', label: 'Waiting for the customer' },
    { key: 'invoiced', label: 'Invoiced' },
    { key: 'cancelled', label: 'Cancelled' },
];

export default function OrdersIndex({ orders, stats, filters }) {
    const filter = useListFilter('sales.orders.index', filters);
    const { can } = useCan();
    const active = filters.status ?? '';

    return (
        <ModuleLayout
            navConfig={navConfig}
            title="Customer orders"
            breadcrumbs={[{ label: 'Sell', href: route('modules.show', 'sales') }, { label: 'Customer orders' }]}
        >
            <Head title="Customer orders" />
            <div className="space-y-4">
                <StatChips items={[
                    { label: 'Waiting for the customer', value: stats.awaiting, tone: stats.awaiting > 0 ? 'orange' : 'slate', icon: ClipboardList, hint: 'parts kept aside' },
                    { label: 'Reserved value', value: `${money(stats.awaiting_value)}` },
                    { label: 'Invoiced today', value: stats.invoiced_today, tone: 'emerald', icon: PackageCheck },
                ]} />

                <ListToolbar
                    filters={filters}
                    onFilter={filter}
                    searchPlaceholder="Order number or customer…"
                    searchClass="w-72"
                    dateRange
                    exportRoute="sales.orders.export"
                >
                    <div className="flex max-w-full flex-wrap items-center gap-1 rounded-lg border border-slate-200 bg-white p-1" role="tablist" aria-label="Status filter">
                        {STATUSES.filter((s) => !s.online || can('sales.online-orders.index')).map((s) => (
                            <button key={s.key} role="tab" aria-selected={active === s.key} onClick={() => filter({ status: s.key })}
                                className={`rounded-md px-3 py-1.5 text-sm font-medium transition ${active === s.key ? 'bg-orange-700 text-white' : 'text-slate-600 hover:bg-slate-100'}`}>
                                {s.label}
                            </button>
                        ))}
                    </div>
                    <Link href={route('sales.orders.create')} className="inline-flex items-center gap-2 rounded-lg bg-orange-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-orange-800">
                        <Plus className="w-4 h-4" />
                        New Order
                    </Link>
                </ListToolbar>

                <DataTable
                    columns={[
                        { key: 'document_number', label: 'Order', sortable: 'document_number', render: (d) => <EntityLink type="order" id={d.id} label={d.document_number} mono className="font-semibold" /> },
                        { key: 'customer', label: 'Customer', render: (d) => <EntityLink type="customer" id={d.customer_id} label={d.customer} /> },
                        { key: 'document_date', label: 'Date', sortable: 'document_date', render: (d) => <span className="tabular-nums text-slate-500">{d.document_date}</span> },
                        { key: 'total_incl', label: 'Total', align: 'right', sortable: 'total_incl', render: (d) => <MoneyDisplay amount={d.total_incl} /> },
                        { key: 'status', label: 'Status', sortable: 'status', render: (d) => <StatusBadge status={d.status} label={d.status === 'confirmed' ? 'waiting for the customer' : undefined} /> },
                    ]}
                    rows={orders.data}
                    pagination={orders}
                    sorting={{ filters, onFilter: filter }}
                    rowHref={(d) => route('sales.orders.show', d.id)}
                    emptyTitle="No customer order"
                    emptyMessage="Take a phoned-in order here, or start from a quote."
                    emptyIcon={ClipboardList}
                />
            </div>
        </ModuleLayout>
    );
}
