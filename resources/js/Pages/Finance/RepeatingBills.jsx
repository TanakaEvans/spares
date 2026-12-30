import { useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { CalendarClock, Plus } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import EmptyState from '@/Components/EmptyState';
import MoneyDisplay from '@/Components/MoneyDisplay';
import RecordDialog from '@/Components/RecordDialog';
import RowActions from '@/Components/RowActions';
import { Card, Field, crumbs, day, input, navConfig, primary, quiet } from '@/Components/MoneyPages';
import Select from '@/Components/Select';
import FindRows from '@/Components/FindRows';
import { useCan } from '@/lib/can';

function Edit({ bill, kinds, branches, onClose }) {
    const form = useForm({ name: bill.name ?? '', branch_id: bill.branch_id ?? branches[0]?.id, gl_account_id: bill.gl_account_id ?? '', payee: bill.payee ?? '', usual_amount: bill.usual_amount ?? '', day_of_month: bill.day_of_month ?? 1 });
    const done = { preserveScroll: true, onSuccess: onClose };
    const set = (k) => (e) => form.setData(k, e.target.value);
    const { data, errors } = form;
    return (
        <RecordDialog open onClose={onClose} title={bill.id ? `Change ${bill.name}` : 'Add a bill that repeats'} dirty={form.isDirty} processing={form.processing} submitDisabled={!data.name || !data.gl_account_id || !data.usual_amount}
            onSubmit={() => (bill.id ? form.patch(route('finance.repeating-bills.update', bill.id), done) : form.post(route('finance.repeating-bills.store'), done))}>
            <Field label="Name" error={errors.name}><input autoFocus value={data.name} maxLength={120} onChange={set('name')} placeholder="Shop rent" className={input} /></Field>
            <Field label="What is it for?" error={errors.gl_account_id}><Select value={data.gl_account_id} onChange={set('gl_account_id')} className={input}><option value="">Choose…</option>{kinds.map((k) => <option key={k.id} value={k.id}>{k.label}</option>)}</Select></Field>
            <Field label="Who is paid?" error={errors.payee}><input value={data.payee} maxLength={150} onChange={set('payee')} className={input} /></Field>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Usual amount" error={errors.usual_amount}><input type="number" min="0" step="0.01" value={data.usual_amount} onChange={set('usual_amount')} className={input} /></Field>
                <Field label="Day of the month" error={errors.day_of_month} hint="31 = the last day"><input type="number" min="1" max="31" value={data.day_of_month} onChange={set('day_of_month')} className={input} /></Field>
            </div>
            {branches.length > 1 && <Field label="Branch" error={errors.branch_id}><Select value={data.branch_id} onChange={set('branch_id')} className={input}>{branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</Select></Field>}
        </RecordDialog>
    );
}

export default function RepeatingBills({ bills, kinds, branches }) {
    const { can } = useCan();
    const [edit, setEdit] = useState(null);
    const change = (b, data) => router.patch(route('finance.repeating-bills.update', b.id), data, { preserveScroll: true });
    const when = (n) => (n < 0 ? 'late' : n === 0 ? 'today' : n === 1 ? 'tomorrow' : `in ${n} days`);
    return (
        <ModuleLayout navConfig={navConfig} title="Bills that repeat" breadcrumbs={crumbs({ label: 'Bills that repeat' })}>
            <div className="max-w-4xl space-y-5">
                <div className="flex flex-wrap items-center gap-4"><p className="min-w-0 flex-1 basis-60 text-base text-slate-700">Rent, wages, insurance. We remind you before the day. Nothing is paid or recorded until you do it.</p><button type="button" onClick={() => setEdit({})} className={primary}><Plus className="h-5 w-5" />Add a bill</button></div>
                {bills.length === 0 ? <EmptyState icon={CalendarClock} title="No bills that repeat yet" /> : <Card><FindRows><ul className="divide-y divide-slate-200">{bills.map((b) => (
                    <li key={b.id} className={`flex flex-wrap items-center gap-x-5 gap-y-2 py-3 ${b.is_active ? '' : 'opacity-60'}`}>
                        <span className="min-w-0 flex-1 basis-48 text-base font-semibold text-slate-900">{b.name}<span className="block text-sm font-normal text-slate-600">{[b.kind, b.payee, branches.length > 1 && b.branch].filter(Boolean).join(', ')}</span></span>
                        <span className="text-base text-slate-800">{b.is_active ? <>{day(b.next_due)}<span className={`block text-sm ${b.days < 0 ? 'text-red-700' : 'text-slate-600'}`}>{when(b.days)}</span></> : 'stopped'}</span>
                        <MoneyDisplay amount={b.usual_amount} className="font-semibold" />
                        {b.is_active && can('finance.expenses.create') && <Link href={route('finance.expenses.create', { repeating: b.id })} className={quiet}>Record it</Link>}
                        <RowActions label={`More for ${b.name}`} actions={[{ label: 'Change', onSelect: () => setEdit(b) }, b.is_active && { label: 'Nothing to pay this month', onSelect: () => router.post(route('finance.repeating-bills.skip', b.id), {}, { preserveScroll: true }) }, { label: b.is_active ? 'Stop it' : 'Start it again', onSelect: () => change(b, { is_active: !b.is_active }) }]} />
                    </li>))}</ul></FindRows></Card>}
            </div>
            {edit && <Edit bill={edit} kinds={kinds} branches={branches} onClose={() => setEdit(null)} />}
        </ModuleLayout>
    );
}
