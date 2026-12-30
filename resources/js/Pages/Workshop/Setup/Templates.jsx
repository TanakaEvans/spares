import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import DataTable from '@/Components/DataTable';
import RecordDialog from '@/Components/RecordDialog';
import StatusBadge from '@/Components/StatusBadge';
import { Field, crumbs, input, navConfig, primary, quiet } from '@/Components/Workshop/kit';
import { useCan } from '@/lib/can';

/** The workshop's own lists of what to look at. */
export default function Templates({ templates }) {
    const may = useCan().can('workshop.templates.save');
    const [editing, setEditing] = useState(null);
    return (
        <ModuleLayout navConfig={navConfig} title="Inspection Templates" breadcrumbs={crumbs({ label: 'Inspection Templates' })}
            actions={may && <button type="button" onClick={() => setEditing({})} className={primary}>New template</button>}>
            <DataTable rows={templates} emptyTitle="No templates yet" emptyMessage="Make a list for each kind of inspection, for example Full check or Brakes only."
                columns={[
                    { key: 'name', label: 'Template', render: (t) => <span className="font-semibold text-slate-900">{t.name}</span> },
                    { key: 'items', label: 'What to look at', render: (t) => `${t.items.length}: ${t.items.slice(0, 5).join(', ')}${t.items.length > 5 ? '…' : ''}` },
                    { key: 'is_active', label: 'Status', render: (t) => <StatusBadge status={t.is_active ? 'active' : 'inactive'} /> },
                    ...(may ? [{ key: 'do', label: '', align: 'right', render: (t) => <button type="button" onClick={() => setEditing(t)} className={quiet}>Change</button> }] : []),
                ]} />
            {editing && <TemplateForm key={editing.id ?? 'new'} template={editing} onClose={() => setEditing(null)} />}
        </ModuleLayout>
    );
}

function TemplateForm({ template, onClose }) {
    const form = useForm({ name: template.name ?? '', items: (template.items ?? []).join('\n'), is_active: template.is_active ?? true });
    const { data, setData, errors } = form;
    return (
        <RecordDialog open onClose={onClose} title={template.id ? 'Change the template' : 'New inspection template'} processing={form.processing} dirty={form.isDirty} submitDisabled={!data.name.trim() || !data.items.trim()}
            onSubmit={() => form.post(route('workshop.templates.save', template.id ? { template: template.id } : {}), { preserveScroll: true, onSuccess: onClose })}>
            <Field label="Name" error={errors.name}><input autoFocus maxLength={100} value={data.name} onChange={(e) => setData('name', e.target.value)} className={input} /></Field>
            <Field label="What to look at, one on each line" error={errors.items}><textarea rows={12} value={data.items} onChange={(e) => setData('items', e.target.value)} className={`${input} py-2`} /></Field>
            <label className="flex min-h-11 items-center gap-3 text-base text-slate-900"><input type="checkbox" checked={data.is_active} onChange={(e) => setData('is_active', e.target.checked)} className="h-5 w-5 rounded border-slate-400 text-orange-700" />We use this</label>
        </RecordDialog>
    );
}
