import { Head, Link } from '@inertiajs/react';
import { Eye, Pencil, Plus, Trash2, Upload } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/inventory';
import DataTable from '@/Components/DataTable';
import EntityLink from '@/Components/EntityLink';
import ListToolbar from '@/Components/ListToolbar';
import NumberRead from '@/Components/NumberRead';
import RowActions from '@/Components/RowActions';
import StatusBadge from '@/Components/StatusBadge';
import Select from '@/Components/Select';
import { useListFilter } from '@/lib/listFilters';
import { useDeleteRecord } from '@/lib/records';

export default function PartsIndex({ parts, categories, brands = [], filters, numberRead }) {
    const filter = useListFilter('inventory.parts.index', filters);
    const { confirmDelete, deleteDialog } = useDeleteRecord();

    return (
        <ModuleLayout
            navConfig={navConfig}
            title="Parts Catalogue"
            breadcrumbs={[
                { label: 'Inventory', href: route('modules.show', 'inventory') },
                { label: 'Parts' },
            ]}
        >
            <Head title="Parts Catalogue" />

            <div className="space-y-4">
                {filters.no_code && (
                    <p className="flex flex-wrap items-center gap-x-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-base text-slate-900">
                        Only parts without an HS code. Give the code to their part type, or open the part.
                        <Link href={route('inventory.parts.index')} className="font-medium text-orange-800 underline">Show all parts</Link>
                    </p>
                )}
                <ListToolbar
                    filters={filters}
                    onFilter={filter}
                    searchPlaceholder="Part no, car, engine no, VIN, number plate…"
                    searchClass="w-80"
                    exportRoute="inventory.parts.export"
                >
                    <Select
                        aria-label="Filter by category"
                        value={filters.category_id ?? ''}
                        onChange={(e) => filter({ category_id: e.target.value })}
                        className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">All categories</option>
                        {categories.map((c) => (
                            <option key={c.id} value={c.id}>{c.parent_id ? '  ' : ''}{c.name}</option>
                        ))}
                    </Select>
                    <Select
                        aria-label="Filter by brand"
                        value={filters.brand_id ?? ''}
                        onChange={(e) => filter({ brand_id: e.target.value })}
                        className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">All brands</option>
                        {brands.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                    </Select>
                    <Select
                        aria-label="Filter by status"
                        value={filters.status ?? ''}
                        onChange={(e) => filter({ status: e.target.value })}
                        className="rounded-lg border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">All statuses</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </Select>
                    <Link
                        href={route('imports.show', 'parts')}
                        className="inline-flex items-center gap-2 rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50"
                    >
                        <Upload className="w-4 h-4" />
                        Import CSV
                    </Link>
                    <Link
                        href={route('inventory.parts.create')}
                        className="inline-flex items-center gap-2 rounded-lg bg-orange-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-orange-800 transition-colors"
                    >
                        <Plus className="w-4 h-4" />
                        New Part
                    </Link>
                </ListToolbar>
                {numberRead && <div className="overflow-hidden rounded-lg"><NumberRead read={numberRead} onSearch={(search) => filter({ search })} /></div>}

                <DataTable
                    columns={[
                        {
                            key: 'part_number', label: 'Part No',
                            render: (p) => (
                                <div>
                                    <EntityLink type="part" id={p.id} label={p.part_number} mono className="font-semibold" />
                                    {p.superseded_by && (
                                        <span className="block text-xs text-amber-600">
                                            → <EntityLink type="part" id={p.superseded_by_id} label={p.superseded_by} mono className="text-amber-700" />
                                        </span>
                                    )}
                                </div>
                            ),
                        },
                        { key: 'description', label: 'Description', sortable: 'description', render: (p) => <span className="text-slate-700">{p.description}</span> },
                        { key: 'brand', label: 'Brand', render: (p) => <EntityLink type="brand" id={p.brand_id} label={p.brand} muted /> },
                        { key: 'category', label: 'Category', render: (p) => <EntityLink type="category" id={p.category_id} label={p.category} muted /> },
                        {
                            key: 'qty_available', label: 'Available', align: 'right',
                            render: (p) => p.qty_available > 0
                                ? <span className="text-green-700 font-semibold">{p.qty_available}</span>
                                : <span className="text-slate-600">0</span>,
                        },
                        { key: 'is_active', label: 'Status', sortable: 'is_active', render: (p) => <StatusBadge status={p.is_active ? 'active' : 'inactive'} /> },
                        {
                            key: 'actions', label: '', align: 'right', render: (p) => (
                                <RowActions actions={[
                                    { label: 'Open', icon: Eye, href: route('inventory.parts.show', p.id) },
                                    { label: 'Edit', icon: Pencil, href: route('inventory.parts.edit', p.id) },
                                    { label: 'Delete', icon: Trash2, destructive: true, onSelect: () => confirmDelete({ url: route('inventory.parts.destroy', p.id), label: `part ${p.part_number}`, message: 'Parts with stock or document history are deactivated — a never-used part is deleted outright.' }) },
                                ]} />
                            ),
                        },
                    ]}
                    rows={parts.data}
                    pagination={parts}
                    sorting={{ filters, onFilter: filter }}
                    rowHref={(p) => route('inventory.parts.show', p.id)}
                    emptyTitle="No parts match"
                    emptyMessage="Try another number — the search also covers OEM numbers, barcodes and matching numbers."
                    emptyAction={
                        <Link
                            href={route('inventory.parts.create')}
                            className="inline-flex items-center gap-2 rounded-lg bg-orange-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-orange-800"
                        >
                            <Plus className="w-4 h-4" />
                            Add this part
                        </Link>
                    }
                />
            </div>

            {deleteDialog}
        </ModuleLayout>
    );
}
