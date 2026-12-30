import { useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { Plus, Repeat } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import ConfirmDialog from '@/Components/ConfirmDialog';
import EmptyState from '@/Components/EmptyState';
import MoneyDisplay from '@/Components/MoneyDisplay';
import RecordDialog from '@/Components/RecordDialog';
import { DepartmentPick } from '@/Components/BooksParts';
import { Card, Field, Pills, crumbs, input, navConfig, primary, quiet } from '@/Components/MoneyPages';
import Select from '@/Components/Select';
import FindRows from '@/Components/FindRows';
import { useCan } from '@/lib/can';
import { place, today } from '@/lib/local';

const month = (d) => new Date(`${d}T00:00:00`).toLocaleDateString(place(), { month: 'long', year: 'numeric' });
const HELP = {
    same: 'The same entry on the last day of every month.',
    ahead: 'You already paid for more months, for example a year of insurance. Each month gets its own part of the cost.',
    to_come: 'The month had a cost, but its bill comes later. It counts in this month, and is taken back on the first of the next.',
};

function Add({ kinds, branches, departments, costs, accounts, onClose }) {
    const line = () => ({ account: '', debit: '', credit: '' });
    const form = useForm({ kind: 'ahead', name: '', branch_id: branches[0]?.id, department_id: null, account_id: '', amount: '', first_month: today().slice(0, 7), months: 12, lines: [line(), line()] });
    const { data, setData, errors } = form;
    const same = data.kind === 'same';
    const put = (i, values) => setData('lines', data.lines.map((l, n) => (n === i ? { ...l, ...values } : l)));
    const sum = (k) => data.lines.reduce((n, l) => n + (Number(l[k]) || 0), 0);
    const ok = data.name && data.first_month && (same ? sum('debit') > 0 && Math.abs(sum('debit') - sum('credit')) < 0.005 : data.account_id && Number(data.amount) > 0);
    const save = () => {
        form.transform((d) => ({ ...d, first_month: `${d.first_month}-01`, months: d.kind === 'to_come' ? null : d.months || null, lines: d.kind === 'same' ? d.lines.filter((l) => l.account) : null, amount: d.kind === 'same' ? null : d.amount, account_id: d.kind === 'same' ? null : d.account_id }));
        form.post(route('finance.standing-entries.store'), { preserveScroll: true, onSuccess: onClose });
    };
    const wrong = errors.lines ?? errors.form ?? Object.entries(errors).find(([k]) => k.startsWith('lines.'))?.[1];
    return (
        <RecordDialog open onClose={onClose} size="lg" title="Add an entry" dirty={form.isDirty} processing={form.processing} submitDisabled={!ok} onSubmit={save}>
            <Pills label="Kind" value={data.kind} onPick={(k) => setData({ ...data, kind: k, months: k === 'ahead' ? 12 : '' })} items={Object.entries(kinds)} />
            <p className="text-base text-slate-700">{HELP[data.kind]}</p>
            <Field label="Name" error={errors.name}><input autoFocus value={data.name} maxLength={150} onChange={(e) => setData('name', e.target.value)} placeholder={data.kind === 'ahead' ? 'Insurance 2027' : data.kind === 'to_come' ? 'Electricity' : 'Interest on the loan'} className={input} /></Field>
            <div className="grid gap-4 sm:grid-cols-2">
                {!same && <Field label="What is it for?" error={errors.account_id}><Select value={data.account_id} onChange={(e) => setData('account_id', e.target.value)} className={input}><option value="">Choose…</option>{costs.map((c) => <option key={c.id} value={c.id}>{c.label}</option>)}</Select></Field>}
                {!same && <Field label={data.kind === 'ahead' ? 'Paid in total, before VAT' : 'About how much?'} error={errors.amount}><input type="number" min="0" step="0.01" value={data.amount} onChange={(e) => setData('amount', e.target.value)} className={input} /></Field>}
                <Field label={data.kind === 'to_come' ? 'Cost of which month?' : 'First month'} error={errors.first_month}><input type="month" value={data.first_month} onChange={(e) => setData('first_month', e.target.value)} className={input} /></Field>
                {data.kind !== 'to_come' && <Field label="For how many months?" error={errors.months} hint={same ? 'Empty = until you stop it.' : undefined}><input type="number" min="1" max="120" value={data.months} onChange={(e) => setData('months', e.target.value)} className={input} /></Field>}
                {branches.length > 1 && <Field label="Branch" error={errors.branch_id}><Select value={data.branch_id} onChange={(e) => setData({ ...data, branch_id: Number(e.target.value), department_id: null })} className={input}>{branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</Select></Field>}
                {!same && <DepartmentPick departments={departments} branch={data.branch_id} value={data.department_id} onChange={(v) => setData('department_id', v)} error={errors.department_id} />}
            </div>
            {data.kind === 'ahead' && <p className="text-base text-slate-700">First record the payment itself under Expenses, in the usual way.</p>}
            {same && <div className="space-y-2">{data.lines.map((l, i) => (
                <div key={i} className="flex flex-wrap gap-2">
                    <Select aria-label="Account" value={l.account} onChange={(e) => put(i, { account: e.target.value })} className={`${input} min-w-48 flex-1`}><option value="">Account…</option>{accounts.map((a) => <option key={a.code} value={a.code}>{a.code} {a.name}</option>)}</Select>
                    <input aria-label="Debit" placeholder="Debit" type="number" min="0" step="0.01" value={l.debit} onChange={(e) => put(i, { debit: e.target.value, credit: '' })} className={`${input} w-32 text-right`} />
                    <input aria-label="Credit" placeholder="Credit" type="number" min="0" step="0.01" value={l.credit} onChange={(e) => put(i, { credit: e.target.value, debit: '' })} className={`${input} w-32 text-right`} />
                </div>))}
                <button type="button" onClick={() => setData('lines', [...data.lines, line()])} className={quiet}><Plus className="h-4 w-4" />One more line</button>
            </div>}
            {wrong && <p role="alert" className="text-base text-red-700">{wrong}</p>}
        </RecordDialog>
    );
}

export default function StandingEntries(props) {
    const { entries, kinds, branches } = props;
    const { can } = useCan();
    const [add, setAdd] = useState(false);
    const [stop, setStop] = useState(null);
    const state = (e) => (!e.is_active ? 'finished' : e.kind === 'to_come' ? 'is taken back next month' : e.months ? `${e.done} of ${e.months} months done` : `${e.done} months done`);
    return (
        <ModuleLayout navConfig={navConfig} title="Entries that repeat" breadcrumbs={crumbs({ label: 'Entries that repeat' })}>
            <div className="max-w-5xl space-y-5">
                <div className="flex flex-wrap items-center gap-4"><p className="min-w-0 flex-1 basis-60 text-base text-slate-700">For whoever keeps the books. These entries are made by themselves on the right day.</p>{can('finance.standing-entries.store') && <button type="button" onClick={() => setAdd(true)} className={primary}><Plus className="h-5 w-5" />Add an entry</button>}</div>
                {entries.length === 0 ? <EmptyState icon={Repeat} title="No entries that repeat yet" /> : <Card><FindRows><ul className="divide-y divide-slate-200">{entries.map((e) => (
                    <li key={e.id} className={`flex flex-wrap items-center gap-x-5 gap-y-2 py-3 ${e.is_active ? '' : 'text-slate-600'}`}>
                        <span className="min-w-0 flex-1 basis-56 text-base font-semibold">{e.name}<span className="block text-sm font-normal text-slate-600">{[kinds[e.kind], e.for, branches.length > 1 && e.branch, `from ${month(e.first_month)}`].filter(Boolean).join(', ')}</span></span>
                        <span className="text-base">{state(e)}{e.left > 0 && <span className="block text-sm text-slate-600"><MoneyDisplay amount={e.left} /> still to come</span>}</span>
                        <MoneyDisplay amount={e.amount} className="font-semibold" />
                        {e.journal_id && can('finance.journals.show') && <Link href={route('finance.journals.show', e.journal_id)} className={quiet}>Last entry</Link>}
                        {e.is_active && e.kind !== 'to_come' && can('finance.standing-entries.stop') && <button type="button" onClick={() => setStop(e)} className={quiet}>Stop</button>}
                    </li>))}</ul></FindRows></Card>}
            </div>
            {add && <Add {...props} onClose={() => setAdd(false)} />}
            <ConfirmDialog open={!!stop} onCancel={() => setStop(null)} title={`Stop ${stop?.name}?`} confirmLabel="Stop it" message={stop?.kind === 'ahead' ? 'The rest becomes a cost today.' : 'No more entries are made. What is in the books stays.'}
                onConfirm={() => router.post(route('finance.standing-entries.stop', stop.id), {}, { preserveScroll: true, onFinish: () => setStop(null) })} />
        </ModuleLayout>
    );
}
