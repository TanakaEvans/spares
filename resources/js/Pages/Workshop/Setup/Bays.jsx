import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import DataTable from '@/Components/DataTable';
import EntityLink from '@/Components/EntityLink';
import RecordDialog from '@/Components/RecordDialog';
import Select from '@/Components/Select';
import StatusBadge from '@/Components/StatusBadge';
import { Field, crumbs, input, navConfig, primary, quiet } from '@/Components/Workshop/kit';
import { useCan } from '@/lib/can';

export default function Bays({ bays, branches }) {
    const may = useCan().can('workshop.bays.save');
    const [editing, setEditing] = useState(null);
    return (
        <ModuleLayout navConfig={navConfig} title="Workshop Bays" breadcrumbs={crumbs({ label: 'Workshop Bays' })}
            actions={may && <button type="button" onClick={() => setEditing({})} className={primary}>New bay</button>}>
            <DataTable rows={bays} emptyTitle="No bays yet" emptyMessage="Add each lift or place where a car can stand. Then you can say which car is where."
                columns={[
                    { key: 'name', label: 'Bay', render: (b) => <span className="font-semibold text-slate-900">{b.name}</span> },
                    { key: 'kind', label: 'What it is', render: (b) => b.kind ?? '—' },
                    { key: 'branch', label: 'Branch' },
                    { key: 'job', label: 'Now', render: (b) => (b.job ? <><EntityLink type="job" id={b.job.id} label={b.job.number} mono /> <EntityLink type="vehicle" id={b.job.plate_id} label={b.job.plate} /></> : b.is_active ? 'Free' : '—') },
                    { key: 'is_active', label: 'Status', render: (b) => <StatusBadge status={b.is_active ? 'active' : 'inactive'} /> },
                    ...(may ? [{ key: 'do', label: '', align: 'right', render: (b) => <button type="button" onClick={() => setEditing(b)} className={quiet}>Change</button> }] : []),
                ]} />
            {editing && <BayForm key={editing.id ?? 'new'} bay={editing} branches={branches} onClose={() => setEditing(null)} />}
        </ModuleLayout>
    );
}

function BayForm({ bay, branches, onClose }) {
    const form = useForm({ branch_id: bay.branch_id ?? branches[0]?.id ?? '', name: bay.name ?? '', kind: bay.kind ?? '', is_active: bay.is_active ?? true });
    const { data, setData, errors } = form;
    return (
        <RecordDialog open onClose={onClose} title={bay.id ? 'Change the bay' : 'New bay'} processing={form.processing} dirty={form.isDirty} submitDisabled={!data.name.trim()}
            onSubmit={() => form.post(route('workshop.bays.save', bay.id ? { bay: bay.id } : {}), { preserveScroll: true, onSuccess: onClose })}>
            {!bay.id && branches.length > 1 && <Field label="Branch" error={errors.branch_id}><Select value={data.branch_id} onChange={(e) => setData('branch_id', e.target.value)} className={input}>{branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</Select></Field>}
            <Field label="Name" error={errors.name ?? errors.branch_id}><input autoFocus maxLength={60} value={data.name} onChange={(e) => setData('name', e.target.value)} className={input} placeholder="Lift 1" /></Field>
            <Field label="What it is (may stay empty)" error={errors.kind}><input maxLength={60} value={data.kind} onChange={(e) => setData('kind', e.target.value)} className={input} placeholder="Two-post lift, wheel alignment" /></Field>
            <label className="flex min-h-11 items-center gap-3 text-base text-slate-900"><input type="checkbox" checked={data.is_active} onChange={(e) => setData('is_active', e.target.checked)} className="h-5 w-5 rounded border-slate-400 text-orange-700" />In use</label>
        </RecordDialog>
    );
}
