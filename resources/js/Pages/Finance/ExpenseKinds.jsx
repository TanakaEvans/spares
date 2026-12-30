import { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import RecordDialog from '@/Components/RecordDialog';
import { Card, Field, crumbs, input, navConfig, primary, quiet } from '@/Components/MoneyPages';
import FindRows from '@/Components/FindRows';
import { useFeatures } from '@/lib/can';

function Edit({ kind, onClose }) {
    const { has } = useFeatures();
    const form = useForm({ label: kind.label ?? '', vat: kind.vat ?? true });
    const done = { preserveScroll: true, onSuccess: onClose };
    return (
        <RecordDialog open onClose={onClose} title={kind.id ? 'Change this kind' : 'Add a kind of expense'} dirty={form.isDirty} processing={form.processing} submitDisabled={!form.data.label.trim()}
            onSubmit={() => (kind.id ? form.patch(route('finance.expense-kinds.update', kind.id), done) : form.post(route('finance.expense-kinds.store'), done))}>
            <Field label="Name" error={form.errors.label}><input autoFocus value={form.data.label} maxLength={60} onChange={(e) => form.setData('label', e.target.value)} className={input} /></Field>
            {has('money.vat') && <label className="flex min-h-11 items-center gap-3 text-base text-slate-800"><input type="checkbox" checked={form.data.vat} onChange={(e) => form.setData('vat', e.target.checked)} className="h-5 w-5 accent-orange-700" />There is usually VAT in the price</label>}
        </RecordDialog>
    );
}

export default function ExpenseKinds({ kinds }) {
    const [edit, setEdit] = useState(null);
    const show = (k) => router.patch(route('finance.expense-kinds.update', k.id), { label: k.label, vat: k.vat, shown: !k.shown }, { preserveScroll: true });
    return (
        <ModuleLayout navConfig={navConfig} title="Kinds of expense" breadcrumbs={crumbs({ label: 'Kinds of expense' })}>
            <div className="max-w-3xl space-y-5">
                <div className="flex flex-wrap items-center gap-4"><p className="min-w-0 flex-1 basis-60 text-base text-slate-700">These are the choices when somebody records an expense. Hide what you never use.</p><button type="button" onClick={() => setEdit({})} className={primary}><Plus className="h-5 w-5" />Add a kind</button></div>
                <Card><FindRows><ul className="divide-y divide-slate-200">{kinds.map((k) => (
                    <li key={k.id} className="flex flex-wrap items-center gap-3 py-2"><label className="flex min-h-11 min-w-0 flex-1 items-center gap-3 text-base"><input type="checkbox" checked={k.shown} onChange={() => show(k)} className="h-5 w-5 accent-orange-700" /><span className={k.shown ? 'text-slate-900' : 'text-slate-500'}>{k.label}</span></label><button type="button" onClick={() => setEdit(k)} className={quiet}>Change</button></li>))}</ul></FindRows></Card>
            </div>
            {edit && <Edit kind={edit} onClose={() => setEdit(null)} />}
        </ModuleLayout>
    );
}
