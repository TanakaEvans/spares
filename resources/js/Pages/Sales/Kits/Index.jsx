import { Head, Link, router } from '@inertiajs/react';
import { Boxes, Copy, Plus, Power } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/inventory';
import DataTable from '@/Components/DataTable';
import ListToolbar from '@/Components/ListToolbar';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { Pills } from '@/Components/MoneyPages';
import { useCan } from '@/lib/can';
import { useListFilter } from '@/lib/listFilters';

export default function KitsIndex({ kits, filters, kinds }) {
    const filter = useListFilter('sales.kits.index', filters);
    const { can } = useCan();
    const act = 'flex h-10 w-10 items-center justify-center rounded-lg text-slate-700 hover:bg-slate-100';

    const columns = [
        { key: 'name', label: 'Kit', sortable: 'name', render: (k) => <><Link href={route('sales.kits.edit', k.id)} className="font-semibold text-slate-900 hover:text-orange-800">{k.name}</Link><span className="block text-xs text-slate-600">{k.code} · {k.kind_label}{k.branch ? ` · only at ${k.branch}` : ''}</span></> },
        { key: 'cars', label: 'For', render: (k) => k.cars ? <>{k.cars}{k.more_cars > 0 && ` and ${k.more_cars} more`}</> : 'Any car' },
        { key: 'parts', label: 'Parts', align: 'right' },
        { key: 'price', label: 'Price', align: 'right', render: (k) => k.price > 0 ? <>{k.has_levels && 'from '}<MoneyDisplay amount={k.price} /></> : '—' },
        { key: 'can_make', label: 'Enough stock for', align: 'right', render: (k) => k.can_make === null ? '—' : k.can_make > 0 ? k.can_make : <span className="text-red-700">none: {k.short_part}</span> },
        { key: 'problem', label: '', render: (k) => (
            <div className="flex items-center justify-end gap-1">
                {k.problem && <span className="mr-2 text-sm text-amber-800">{k.problem}</span>}
                {can('sales.kits.copy') && <button type="button" aria-label={`Copy ${k.name}`} title="Copy for another car" className={act} onClick={() => router.post(route('sales.kits.copy', k.id))}><Copy className="h-4 w-4" /></button>}
                {can('sales.kits.toggle') && <button type="button" aria-label={k.is_active ? `Stop selling ${k.name}` : `Sell ${k.name} again`} title={k.is_active ? 'Stop selling' : 'Sell again'} className={act} onClick={() => router.post(route('sales.kits.toggle', k.id), {}, { preserveScroll: true })}><Power className="h-4 w-4" /></button>}
            </div>
        ) },
    ];

    return (
        <ModuleLayout navConfig={navConfig} title="Service kits" breadcrumbs={[{ label: 'Stock', href: route('modules.show', 'inventory') }, { label: 'Service kits' }]}
            actions={can('sales.kits.create') && <Link href={route('sales.kits.create')} className="inline-flex items-center gap-2 rounded-lg bg-orange-700 px-4 py-2.5 font-medium text-white hover:bg-orange-800"><Plus className="h-4 w-4" />New kit</Link>}>
            <Head title="Service kits" />
            <div className="space-y-4">
                <ListToolbar filters={filters} onFilter={filter} searchPlaceholder="Kit name, number or car">
                    <Pills label="Kind of kit" value={filters.kind ?? ''} onPick={(kind) => filter({ kind })} items={[['', 'All'], ...Object.entries(kinds)]} />
                    <Pills label="On sale or not" value={filters.status ?? ''} onPick={(status) => filter({ status })} items={[['', 'On sale'], ['off', 'Not sold']]} />
                </ListToolbar>
                <DataTable columns={columns} rows={kits.data} pagination={kits} sorting={{ filters, onFilter: filter }} emptyIcon={Boxes} emptyTitle="No kits here"
                    emptyMessage="A kit is a set of parts you sell together, such as a minor service for a Hilux." />
            </div>
        </ModuleLayout>
    );
}
