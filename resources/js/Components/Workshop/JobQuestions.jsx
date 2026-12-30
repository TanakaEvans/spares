import { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import EntityLink from '@/Components/EntityLink';
import RecordDialog from '@/Components/RecordDialog';
import { Field, Notice, input, km, quiet } from '@/Components/Workshop/kit';
import { useCan } from '@/lib/can';

/** Things about the whole job that need an answer or that everybody must know. */
export default function JobQuestions({ job }) {
    const { can } = useCan();
    const [free, setFree] = useState(false);
    const mayFree = can('workshop.jobs.no-charge') && !['invoiced', 'closed', 'cancelled', 'no_show', 'booked'].includes(job.status);
    const answer = (same) => router.post(route('workshop.jobs.comeback', job.id), { same }, { preserveScroll: true });
    const early = job.maybe_comeback;

    return (
        <>
            {early && can('workshop.jobs.comeback') && (
                <Notice actions={<><button type="button" className={quiet} onClick={() => answer(true)}>Yes, the same</button><button type="button" className={quiet} onClick={() => answer(false)}>No, something new</button></>}>
                    This car was here {early.days === 0 ? 'today' : `${early.days} day${early.days === 1 ? '' : 's'} ago`} (<EntityLink type="job" id={early.id} label={early.job_number} mono />{early.fault && `: ${early.fault}`}). Is it back for the same problem?
                </Notice>
            )}
            {job.comeback_of && (
                <Notice tone="red" actions={mayFree && !job.no_charge_reason && <button type="button" className={quiet} onClick={() => setFree(true)}>Do it free of charge</button>}>
                    The car came back for the same problem as <EntityLink type="job" id={job.comeback_of.id} label={job.comeback_of.job_number} mono />.
                </Notice>
            )}
            {job.no_charge_reason && (
                <Notice tone="sky" actions={mayFree && <button type="button" className={quiet} onClick={() => router.post(route('workshop.jobs.no-charge', job.id), { reason: '' }, { preserveScroll: true })}>Charge it after all</button>}>
                    <strong className="font-semibold">Free of charge.</strong> {job.no_charge_reason}
                </Notice>
            )}
            {free && <FreeOfCharge job={job} onClose={() => setFree(false)} />}
        </>
    );
}

export function FreeOfCharge({ job, onClose }) {
    const form = useForm({ reason: job.comeback_of ? `Same problem as ${job.comeback_of.job_number}` : '' });
    return (
        <RecordDialog open onClose={onClose} title={`${job.job_number} free of charge`} description="The customer pays nothing. The job still shows what it cost us." submitLabel="Charge nothing" processing={form.processing} submitDisabled={!form.data.reason.trim()}
            onSubmit={() => form.post(route('workshop.jobs.no-charge', job.id), { preserveScroll: true, onSuccess: onClose })}>
            <Field label="Why?" error={form.errors.reason}><input autoFocus maxLength={255} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} className={input} /></Field>
        </RecordDialog>
    );
}

/** Kilometres when the car came and when it leaves. */
export function Kilometres({ job, editable }) {
    const form = useForm({ odometer_in: job.odometer_in ?? '', odometer_out: job.odometer_out ?? '', odometer_reason: '', work_done: job.work_done ?? '' });
    const [open, setOpen] = useState(false);
    const { data, setData, errors } = form;
    const num = (k, label) => <Field label={label} error={k === 'odometer_in' ? undefined : errors[k]}><input type="number" min="0" value={data[k]} onChange={(e) => setData(k, e.target.value)} className={input} /></Field>;
    return (
        <>
            <p className="text-base text-slate-700">Kilometres: {km(job.odometer_in)}{job.odometer_out ? ` when it came, ${km(job.odometer_out)} when it left` : ''}
                {editable && <button type="button" onClick={() => setOpen(true)} className="ml-2 min-h-11 font-medium text-orange-800 underline underline-offset-2">{job.odometer_in ? 'Change' : 'Fill in'}</button>}</p>
            {job.work_done && <p className="whitespace-pre-line text-base text-slate-700">Done: {job.work_done}</p>}
            {open && (
                <RecordDialog open onClose={() => setOpen(false)} title="Kilometres and work done" processing={form.processing} dirty={form.isDirty}
                    onSubmit={() => { form.transform((d) => Object.fromEntries(Object.entries(d).map(([k, v]) => [k, v === '' ? null : v]))); form.patch(route('workshop.jobs.update', job.id), { preserveScroll: true, onSuccess: () => setOpen(false) }); }}>
                    {num('odometer_in', 'When it came')}
                    {errors.odometer_in && <><p role="alert" className="text-base text-red-700">{errors.odometer_in}</p><Field label="Why is it lower now?"><input value={data.odometer_reason} maxLength={255} onChange={(e) => setData('odometer_reason', e.target.value)} className={input} placeholder="New clock fitted" /></Field></>}
                    {num('odometer_out', 'When it leaves (only if it was driven)')}
                    <Field label="What was done, in a few words" error={errors.work_done}><textarea rows={3} maxLength={2000} value={data.work_done} onChange={(e) => setData('work_done', e.target.value)} className={`${input} py-2`} /></Field>
                </RecordDialog>
            )}
        </>
    );
}
