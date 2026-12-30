import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import DataTable from '@/Components/DataTable';
import EntityLink from '@/Components/EntityLink';
import Select from '@/Components/Select';
import { Card, crumbs, input, navConfig, primary, quiet } from '@/Components/Workshop/kit';
import { useCan } from '@/lib/can';

/** Suppliers with a mark: they do work for us. There is no second list of them. */
export default function Providers({ providers, suppliers }) {
    const { can } = useCan();
    const may = can('workshop.providers.save');
    const [pick, setPick] = useState('');
    const set = (id, on) => router.post(route('workshop.providers.save'), { supplier_id: id, on }, { preserveScroll: true, onSuccess: () => setPick('') });
    return (
        <ModuleLayout navConfig={navConfig} title="External Service Providers" breadcrumbs={crumbs({ label: 'External Service Providers' })}>
            <div className="space-y-5">
                {may && (
                    <Card title="Add one">
                        <div className="flex flex-wrap items-center gap-3">
                            <Select value={pick} onChange={(e) => setPick(e.target.value)} aria-label="Supplier" className={`${input} max-w-md`}><option value="">Choose a supplier</option>{suppliers.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</Select>
                            <button type="button" disabled={!pick} onClick={() => set(pick, true)} className={primary}>Add</button>
                            {can('suppliers.create') && <Link href={route('suppliers.create')} className={quiet}>Not a supplier yet</Link>}
                        </div>
                    </Card>
                )}
                <DataTable rows={providers} emptyTitle="Nobody yet" emptyMessage="Add the businesses that do machining, wheel alignment or towing for you."
                    columns={[
                        { key: 'name', label: 'Business', render: (p) => <EntityLink type="supplier" id={p.id} label={p.name} className="font-semibold" /> },
                        { key: 'phone', label: 'Phone', render: (p) => (p.phone ? <a href={`tel:${p.phone}`} className="text-orange-800 underline">{p.phone}</a> : '—') },
                        { key: 'jobs', label: 'Work done for jobs', align: 'right' },
                        ...(may ? [{ key: 'do', label: '', align: 'right', render: (p) => <button type="button" onClick={() => set(p.id, false)} className={quiet}>Take off this list</button> }] : []),
                    ]} />
            </div>
        </ModuleLayout>
    );
}
