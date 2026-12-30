import { Head, Link } from '@inertiajs/react';
import { Plus, CarFront } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/workshop';
import { day, km } from '@/Components/Workshop/kit';
import DataTable from '@/Components/DataTable';
import ListToolbar from '@/Components/ListToolbar';
import EntityLink from '@/Components/EntityLink';
import { useListFilter } from '@/lib/listFilters';

export default function VehiclesIndex({ vehicles, filters }) {
    const filter = useListFilter('workshop.vehicles.index', filters);
    return (
        <ModuleLayout
            navConfig={navConfig}
            title="Cars"
            breadcrumbs={[{ label: 'Workshop', href: route('modules.show', 'workshop') }, { label: 'Cars' }]}
        >
            <Head title="Cars" />
            <div className="space-y-4">
                <ListToolbar
                    filters={filters}
                    onFilter={filter}
                    searchPlaceholder="Number plate, VIN, engine no, make or owner…"
                    searchClass="w-72"
                >
                    <Link href={route('workshop.vehicles.create')} className="inline-flex items-center gap-2 rounded-lg bg-orange-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-orange-800">
                        <Plus className="w-4 h-4" /> Add a car
                    </Link>
                </ListToolbar>
                <DataTable
                    columns={[
                        { key: 'registration', label: 'Number plate', sortable: 'registration', render: (v) => <EntityLink type="vehicle" id={v.id} label={v.registration} mono className="font-semibold" /> },
                        { key: 'make_model', label: 'Car', render: (v) => <EntityLink type="model" id={v.model_id} label={v.make_model} /> },
                        { key: 'year', label: 'Year', sortable: 'year', render: (v) => <span className="tabular-nums text-slate-500">{v.year ?? '—'}</span> },
                        { key: 'customer', label: 'Owner', render: (v) => <EntityLink type="customer" id={v.customer_id} label={v.customer} muted /> },
                        { key: 'next', label: 'Next service', sortable: 'next_service_date', render: (v) => <span className="text-slate-700">{v.next_service_date ? day(v.next_service_date) : v.next_service_km ? km(v.next_service_km) : '—'}</span> },
                    ]}
                    rows={vehicles.data}
                    pagination={vehicles}
                    sorting={{ filters, onFilter: filter }}
                    rowHref={(v) => route('workshop.vehicles.show', v.id)}
                    emptyTitle="No cars"
                    emptyMessage="Add a customer's car to start its history."
                    emptyIcon={CarFront}
                />
            </div>
        </ModuleLayout>
    );
}
