import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import CustomerSearch from '@/Components/CustomerSearch';
import EntityLink from '@/Components/EntityLink';
import RecordDialog from '@/Components/RecordDialog';
import { Field, input } from '@/Components/Workshop/kit';
import Select from '@/Components/Select';
import { VatOnly, useCan } from '@/lib/can';

/** Work on this job that another business does. */
export default function OutsideWork({ job, mayAsk, providers = [], onClose }) {
    const form = useForm({ description: '', outside_by: '', supplier_id: '', cost: '', price: '', ask: false });
    const { data, setData, errors } = form;
    const text = (k, label, more = {}) => <Field label={label} error={errors[k]}><input value={data[k]} onChange={(e) => setData(k, e.target.value)} className={input} {...more} /></Field>;
    const loss = data.cost !== '' && data.price !== '' && Number(data.price) < Number(data.cost);
    return (
        <RecordDialog open onClose={onClose} title="Another business does it" description="For example wheel alignment, machining or towing." submitLabel="Put on the job" processing={form.processing} dirty={form.isDirty} submitDisabled={!data.description.trim() || !data.outside_by.trim() || data.price === ''}
            onSubmit={() => form.post(route('workshop.outside.store', job.id), { preserveScroll: true, onSuccess: onClose })}>
            {errors.outside && <p role="alert" className="text-base text-red-700">{errors.outside}</p>}
            {text('description', 'What do they do?', { autoFocus: true, maxLength: 255 })}
            {providers.length > 0 && (
                <Field label="Who does it?" error={errors.supplier_id}>
                    <Select value={data.supplier_id} onChange={(e) => setData((d) => ({ ...d, supplier_id: e.target.value, outside_by: providers.find((p) => String(p.id) === e.target.value)?.name ?? '' }))} className={input}>
                        <option value="">Somebody else</option>{providers.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                    </Select>
                </Field>
            )}
            {!data.supplier_id && text('outside_by', providers.length > 0 ? 'Their name' : 'Who does it?', { maxLength: 150, autoComplete: 'off' })}
            <div className="grid gap-4 sm:grid-cols-2">
                {text('cost', 'What will they ask? (may stay empty)', { type: 'number', min: 0, step: '0.01' })}
                <Field label={<>What does the customer pay?<VatOnly> Before VAT</VatOnly></>} error={errors.price}><input type="number" min="0" step="0.01" value={data.price} onChange={(e) => setData('price', e.target.value)} className={input} /></Field>
            </div>
            {loss && <p className="text-base font-medium text-red-800">This is less than it costs you.</p>}
            {mayAsk && <label className="flex min-h-11 items-center gap-3 text-base text-slate-900"><input type="checkbox" checked={data.ask} onChange={(e) => setData('ask', e.target.checked)} className="h-5 w-5 rounded border-slate-400 text-orange-700" />Ask the customer first</label>}
        </RecordDialog>
    );
}

/** The bill of the other business. */
export function OutsideBill({ line, job, onClose }) {
    const form = useForm({ total: '', with_vat: false, paid_from: 'later', reference: '', slip: null, approver_username: '', approver_password: '' });
    const { data, setData, errors } = form;
    const needsApproval = !!errors.approver;
    return (
        <RecordDialog open onClose={onClose} title={`The bill of ${line.outside_by}`} description={`${line.description}, for ${job.job_number}`} submitLabel="Save the bill" processing={form.processing} dirty={form.isDirty} submitDisabled={!(Number(data.total) > 0)}
            onSubmit={() => form.post(route('workshop.outside.bill', line.id), { preserveScroll: true, forceFormData: true, onSuccess: onClose, onError: () => setData('approver_password', '') })}>
            {(errors.bill || errors.expense) && <p role="alert" className="text-base text-red-700">{errors.bill ?? errors.expense}</p>}
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Total of the bill" error={errors.total}><input autoFocus type="number" min="0.01" step="0.01" value={data.total} onChange={(e) => setData('total', e.target.value)} className={input} /></Field>
                <Field label="Number on the bill" error={errors.reference}><input maxLength={100} value={data.reference} onChange={(e) => setData('reference', e.target.value)} className={input} /></Field>
            </div>
            <VatOnly><label className="flex min-h-11 items-center gap-3 text-base text-slate-900"><input type="checkbox" checked={data.with_vat} onChange={(e) => setData('with_vat', e.target.checked)} className="h-5 w-5 rounded border-slate-400 text-orange-700" />The bill shows VAT, so we can claim it back</label></VatOnly>
            <Field label="How is it paid?" error={errors.paid_from ?? errors.vat_amount}>
                <Select value={data.paid_from} onChange={(e) => setData('paid_from', e.target.value)} className={input}>
                    <option value="later">Not yet: we pay them later</option>
                    <option value="till">Cash from the till</option>
                    <option value="bank">Bank card or transfer</option>
                </Select>
            </Field>
            <Field label="Photo of the bill (may stay empty)" error={errors.slip}><input type="file" accept="image/*,application/pdf" onChange={(e) => setData('slip', e.target.files[0] ?? null)} className="block w-full text-base" /></Field>
            {(needsApproval || data.approver_username) && (
                <div className="space-y-3 rounded-lg border border-amber-300 bg-amber-50 p-4">
                    <p className="text-base text-amber-950">{errors.approver ?? 'Somebody who may approve this must enter their own login.'}</p>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Their username"><input autoComplete="off" value={data.approver_username} onChange={(e) => setData('approver_username', e.target.value)} className={input} /></Field>
                        <Field label="Their password"><input type="password" autoComplete="new-password" value={data.approver_password} onChange={(e) => setData('approver_password', e.target.value)} className={input} /></Field>
                    </div>
                </div>
            )}
        </RecordDialog>
    );
}

/** Who gets the invoice, when that is not the person who brings the car. */
export function Payer({ job, editable }) {
    const { can } = useCan();
    const [open, setOpen] = useState(false);
    const [payer, setPayer] = useState(job.pays_else ? job.payer : null);
    const form = useForm({ bill_to_customer_id: job.pays_else ? job.payer.id : null, order_number: job.order_number ?? '' });
    const may = editable && job.customer && can('workshop.jobs.payer');
    if (!may && !job.pays_else && !job.order_number) return null;
    const pick = (c) => { setPayer(c); form.setData('bill_to_customer_id', c?.id ?? null); };
    return (
        <>
            <p className="mt-3 text-base text-slate-700">Who pays: {job.pays_else ? <EntityLink type="customer" id={job.payer.id} label={job.payer.name} className="font-medium" /> : 'the customer'}{job.order_number && `, order number ${job.order_number}`}
                {may && <button type="button" onClick={() => setOpen(true)} className="ml-2 min-h-11 font-medium text-orange-800 underline underline-offset-2">Change</button>}</p>
            {open && (
                <RecordDialog open onClose={() => setOpen(false)} title="Who pays for this job?" submitLabel="Save" processing={form.processing} dirty={form.isDirty}
                    onSubmit={() => form.post(route('workshop.jobs.payer', job.id), { preserveScroll: true, onSuccess: () => setOpen(false) })}>
                    <div><p className="mb-1 text-base font-medium text-slate-900">A fleet, an insurance or somebody else</p><CustomerSearch value={payer} onChange={pick} />
                        <p className="mt-1 text-base text-slate-700">Leave it empty when {job.customer.name} pays.</p></div>
                    <Field label="Their order or claim number (may stay empty)" error={form.errors.order_number ?? form.errors.payer}><input maxLength={60} value={form.data.order_number} onChange={(e) => form.setData('order_number', e.target.value)} className={input} /></Field>
                </RecordDialog>
            )}
        </>
    );
}
