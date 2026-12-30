import { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import DataTable from '@/Components/DataTable';
import RecordDialog from '@/Components/RecordDialog';
import Select from '@/Components/Select';
import StatusBadge from '@/Components/StatusBadge';
import { Card, Field, crumbs, input, navConfig, primary, quiet } from '@/Components/Workshop/kit';
import { useCan } from '@/lib/can';

/** What this workshop offers, in its own words, and what each service puts on a job. */
export default function Services({ services, categories, labourCodes, kits, templates }) {
    const { can } = useCan();
    const [editing, setEditing] = useState(null);
    const [kind, setKind] = useState(null);
    const may = can('workshop.services.save');
    return (
        <ModuleLayout navConfig={navConfig} title="Service Catalogue" breadcrumbs={crumbs({ label: 'Service Catalogue' })}
            actions={may && <button type="button" onClick={() => setEditing({})} className={primary}>New service</button>}>
            <div className="space-y-6">
                <DataTable rows={services} emptyTitle="No services yet" emptyMessage="Add what you offer, for example Minor service or Brake check. On a job you then choose it in one go."
                    columns={[
                        { key: 'name', label: 'Service', render: (s) => <><span className="font-semibold text-slate-900">{s.name}</span>{s.description && <span className="block text-slate-700">{s.description}</span>}</> },
                        { key: 'category', label: 'Kind', render: (s) => s.category ?? '—' },
                        { key: 'puts', label: 'Puts on the job', render: (s) => s.puts.map((p) => <span key={p} className="block">{p}</span>) },
                        { key: 'is_active', label: 'Status', render: (s) => <StatusBadge status={s.is_active ? 'active' : 'inactive'} /> },
                        ...(may ? [{ key: 'do', label: '', align: 'right', render: (s) => <button type="button" onClick={() => setEditing(s)} className={quiet}>Change</button> }] : []),
                    ]} />
                <Card title="Kinds of service">
                    <ul className="divide-y divide-slate-200">
                        {categories.map((c) => (
                            <li key={c.id} className="flex flex-wrap items-center gap-3 py-2 text-base text-slate-900"><span className="flex-1">{c.name} <span className="text-slate-600">({c.services_count})</span></span>
                                {can('workshop.services.kinds.save') && <button type="button" onClick={() => setKind(c)} className={quiet}>Change</button>}
                                {can('workshop.services.kinds.drop') && <button type="button" onClick={() => router.delete(route('workshop.services.kinds.drop', c.id), { preserveScroll: true })} className={quiet}>Take away</button>}</li>
                        ))}
                    </ul>
                    {categories.length === 0 && <p className="text-base text-slate-700">No kinds yet. They are only for sorting: Brakes, Engine, Electrical.</p>}
                    {can('workshop.services.kinds.save') && <button type="button" onClick={() => setKind({})} className={`${quiet} mt-3`}>New kind</button>}
                </Card>
            </div>
            {editing && <ServiceForm key={editing.id ?? 'new'} service={editing} {...{ categories, labourCodes, kits, templates }} onClose={() => setEditing(null)} />}
            {kind && <KindForm key={kind.id ?? 'new'} kind={kind} onClose={() => setKind(null)} />}
        </ModuleLayout>
    );
}

function ServiceForm({ service, categories, labourCodes, kits, templates, onClose }) {
    const form = useForm({ name: service.name ?? '', description: service.description ?? '', service_category_id: service.service_category_id ?? '', labour_code_id: service.labour_code_id ?? '', kit_id: service.kit_id ?? '', inspection_template_id: service.inspection_template_id ?? '', is_active: service.is_active ?? true });
    const { data, setData, errors } = form;
    const pick = (key, label, list, say, none = 'None') => (
        <Field label={label} error={errors[key]}><Select value={data[key]} onChange={(e) => setData(key, e.target.value)} className={input}><option value="">{none}</option>{list.map((x) => <option key={x.id} value={x.id}>{say(x)}</option>)}</Select></Field>
    );
    return (
        <RecordDialog open onClose={onClose} title={service.id ? 'Change the service' : 'New service'} processing={form.processing} dirty={form.isDirty} submitDisabled={!data.name.trim()}
            onSubmit={() => form.post(route('workshop.services.save', service.id ? { service: service.id } : {}), { preserveScroll: true, onSuccess: onClose })}>
            <Field label="Name" error={errors.name}><input autoFocus maxLength={120} value={data.name} onChange={(e) => setData('name', e.target.value)} className={input} /></Field>
            <Field label="What it is (may stay empty)" error={errors.description}><input maxLength={500} value={data.description} onChange={(e) => setData('description', e.target.value)} className={input} /></Field>
            {pick('service_category_id', 'Kind', categories, (c) => c.name)}
            <p className="text-base font-medium text-slate-900">What does it put on the job?</p>
            {pick('inspection_template_id', 'Inspection', templates, (t) => t.name)}
            {pick('labour_code_id', 'Labour', labourCodes, (l) => `${l.description} (${l.code})`)}
            {pick('kit_id', 'Service package or kit', kits, (k) => `${k.name} (${k.code})`)}
            <label className="flex min-h-11 items-center gap-3 text-base text-slate-900"><input type="checkbox" checked={data.is_active} onChange={(e) => setData('is_active', e.target.checked)} className="h-5 w-5 rounded border-slate-400 text-orange-700" />We offer this</label>
        </RecordDialog>
    );
}

function KindForm({ kind, onClose }) {
    const form = useForm({ name: kind.name ?? '', sort_order: kind.sort_order ?? 0 });
    return (
        <RecordDialog open onClose={onClose} title={kind.id ? 'Change the kind' : 'New kind of service'} processing={form.processing} dirty={form.isDirty} submitDisabled={!form.data.name.trim()}
            onSubmit={() => form.post(route('workshop.services.kinds.save', kind.id ? { category: kind.id } : {}), { preserveScroll: true, onSuccess: onClose })}>
            <Field label="Name" error={form.errors.name}><input autoFocus maxLength={80} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} className={input} /></Field>
            <Field label="Place in the list (low numbers first)" error={form.errors.sort_order}><input type="number" min="0" max="999" value={form.data.sort_order} onChange={(e) => form.setData('sort_order', e.target.value)} className={input} /></Field>
        </RecordDialog>
    );
}
