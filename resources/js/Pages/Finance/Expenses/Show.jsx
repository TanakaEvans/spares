import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import EntityLink from '@/Components/EntityLink';
import MoneyDisplay from '@/Components/MoneyDisplay';
import NextStep from '@/Components/NextStep';
import RecordDialog from '@/Components/RecordDialog';
import StatusBadge from '@/Components/StatusBadge';
import { Card, Field, crumbs, day, input, navConfig, quiet } from '@/Components/MoneyPages';
import { useCan } from '@/lib/can';
import { STATUS } from './Index';

export default function ExpenseShow({ expense: e }) {
    const { can } = useCan();
    const [open, setOpen] = useState(false);
    const form = useForm({ reason: '' });
    const facts = [
        ['Date', day(e.date)], ['Paid to', e.supplier_id ? <EntityLink type="supplier" id={e.supplier_id} label={e.payee} /> : e.payee], ['Paid from', e.from], ['Pay before', e.due_date && day(e.due_date)], ['Branch', e.branch],
        ['Before VAT', e.vat > 0 && <MoneyDisplay amount={e.amount_excl} />], ['VAT', e.vat > 0 && <MoneyDisplay amount={e.vat} />], ['Number on the slip', e.reference], ['Note', e.note],
        ['Recorded by', e.by?.name], ['Approved by', e.approved_by && e.approved_by.id !== e.by?.id && e.approved_by.name], ['Journal', e.journal && can('finance.journals.show') && <EntityLink type="journal" id={e.journal.id} label={e.journal.journal_number} />],
    ].filter(([, v]) => v);
    return (
        <ModuleLayout navConfig={navConfig} title={`${e.kind}: ${e.expense_number}`} breadcrumbs={crumbs({ label: 'Expenses', href: route('finance.expenses.index') }, { label: e.expense_number })}>
            <div className="max-w-4xl space-y-5">
                {e.status === 'unpaid' && <NextStep main={can('finance.payments.create') ? { label: 'Pay this bill', href: route('finance.payments.create', { supplier_id: e.supplier_id }) } : null}><MoneyDisplay amount={e.owing} /> is still to pay.</NextStep>}
                {e.cancelled && <p className="rounded-lg bg-slate-100 px-4 py-3 text-base text-slate-800">Cancelled on {day(e.cancelled.when)} by {e.cancelled.by}: {e.cancelled.why}</p>}
                <Card>
                    <div className="mb-4 flex flex-wrap items-center gap-3"><p className={`text-3xl font-bold text-slate-900 ${e.cancelled ? 'line-through' : ''}`}><MoneyDisplay amount={e.total} /></p><StatusBadge status={e.status} label={STATUS[e.status]} /></div>
                    <dl className="grid gap-x-8 gap-y-3 sm:grid-cols-2">{facts.map(([k, v]) => <div key={k}><dt className="text-sm text-slate-600">{k}</dt><dd className="whitespace-pre-line text-base text-slate-900">{v}</dd></div>)}</dl>
                </Card>
                {e.payments.length > 0 && <Card title="Payments"><ul className="divide-y divide-slate-200">{e.payments.map((p) => <li key={p.id} className="flex gap-4 py-2 text-base"><EntityLink type="payment" id={p.id} label={p.number} /><span className="flex-1 text-slate-600">{day(p.date)}</span><MoneyDisplay amount={p.amount} /></li>)}</ul></Card>}
                {e.slip && <Card title="Slip"><a href={route('finance.expenses.slip', e.id)} target="_blank" rel="noreferrer" className="inline-block">{e.slip === 'image' ? <img src={route('finance.expenses.slip', e.id)} alt="Photo of the slip" className="max-h-96 rounded-lg border border-slate-200" /> : <span className={quiet}><FileText className="h-5 w-5" />Open the slip</span>}</a></Card>}
                {!e.cancelled && e.payments.length === 0 && can('finance.expenses.cancel') && <button type="button" onClick={() => setOpen(true)} className={quiet}>Cancel this expense</button>}
            </div>
            <RecordDialog open={open} onClose={() => setOpen(false)} title="Cancel this expense?" description="A saved expense cannot be changed. Cancel it, then record the right one. The money goes back to where it came from in the books." submitLabel="Cancel the expense" processing={form.processing} submitDisabled={!form.data.reason.trim()}
                onSubmit={() => form.post(route('finance.expenses.cancel', e.id), { preserveScroll: true, onSuccess: () => setOpen(false) })}>
                <Field label="Why?" error={form.errors.reason}><input value={form.data.reason} maxLength={255} onChange={(x) => form.setData('reason', x.target.value)} className={input} autoFocus /></Field>
            </RecordDialog>
        </ModuleLayout>
    );
}
