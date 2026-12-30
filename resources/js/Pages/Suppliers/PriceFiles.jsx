import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { FileUp } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/purchasing';
import DataTable from '@/Components/DataTable';
import EntityLink from '@/Components/EntityLink';
import ListToolbar from '@/Components/ListToolbar';
import RecordDialog from '@/Components/RecordDialog';
import Select from '@/Components/Select';
import StatusBadge from '@/Components/StatusBadge';
import { day, Field, Pills, primary } from '@/Components/MoneyPages';
import { useListFilter } from '@/lib/listFilters';

export const STATE = { pending: 'Not used yet', active: 'In use', superseded: 'Replaced' };

/** Price files of all suppliers, the newest first. */
export default function PriceFiles({ lists, filters, suppliers }) {
    const go = useListFilter('suppliers.pricelists.index', filters);
    const [asking, setAsking] = useState(false);
    const [supplier, setSupplier] = useState('');
    return (
        <ModuleLayout navConfig={navConfig} title="Supplier prices" breadcrumbs={[{ label: 'Buy', href: '/modules/purchasing' }, { label: 'Supplier prices' }]}
            actions={<button type="button" className={primary} onClick={() => setAsking(true)}><FileUp className="h-4 w-4" />Load a price file</button>}>
            <Head title="Supplier prices" />
            <div className="space-y-4">
                <Pills label="Which files" value={filters.status ?? ''} onPick={(status) => go({ status: status || undefined })} items={[['', 'All'], ['pending', 'Not used yet'], ['active', 'In use'], ['superseded', 'Replaced']]} />
                <ListToolbar filters={filters} onFilter={go} searchPlaceholder="Supplier or name of the file" dateRange={false} />
                <DataTable rows={lists.data} pagination={lists} emptyTitle="No price files yet" emptyMessage="Load the file your supplier sent you. You see what changed before anything is used." columns={[
                    { key: 'supplier', label: 'Supplier', render: (l) => <EntityLink type="supplier" id={l.supplier_id} label={l.supplier} /> },
                    { key: 'name', label: 'File', render: (l) => <Link href={route('suppliers.pricelists.changes', [l.supplier_id, l.id])} className="font-medium text-orange-800 underline underline-offset-2">{l.name}</Link> },
                    { key: 'date', label: 'From', render: (l) => day(l.date) },
                    { key: 'matched_count', label: 'Our parts', align: 'right' },
                    { key: 'unmatched_count', label: 'Not ours', align: 'right' },
                    { key: 'status', label: 'State', render: (l) => <StatusBadge status={l.status} label={STATE[l.status]} /> },
                ]} />
            </div>
            <RecordDialog open={asking} onClose={() => setAsking(false)} title="Whose prices?" submitLabel="Go on" submitDisabled={!supplier} onSubmit={() => router.visit(route('suppliers.pricelists.import', supplier))}>
                <Field label="Supplier"><Select aria-label="Supplier" value={supplier ?? ''} onChange={(e) => setSupplier(e.target.value)} className="w-full rounded-lg border border-slate-300 px-3 py-2"><option value="">Choose the supplier</option>{suppliers.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</Select></Field>
            </RecordDialog>
        </ModuleLayout>
    );
}
