import { useEffect, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Banknote, FileText, MessageCircle, Printer, Trash2, Wrench } from 'lucide-react';
import ConfirmDialog from '@/Components/ConfirmDialog';
import MoneyDisplay from '@/Components/MoneyDisplay';
import NextStep from '@/Components/NextStep';
import RecordDialog from '@/Components/RecordDialog';
import { SendDialog } from '@/Components/SendButton';
import StatusBadge from '@/Components/StatusBadge';
import PaymentDialog from '@/Components/Sales/PaymentDialog';
import { Card, Field, Notice, Pills, day, input, quiet } from '@/Components/Workshop/kit';
import { useCan } from '@/lib/can';

export const PRIORITIES = [['safety', 'Not safe to drive'], ['soon', 'Soon'], ['next_service', 'At the next service']];
const VIA = [['in_person', 'Here'], ['phone', 'On the phone'], ['whatsapp', 'On WhatsApp']];
const SAID = { in_person: 'here', phone: 'on the phone', whatsapp: 'on WhatsApp' };
const LOOK = { draft: ['draft', 'not sent yet'], sent: ['pending', 'waiting for the answer'], approved: ['approved', 'customer said yes'], part_approved: ['approved', 'yes to a part of it'], declined: ['rejected', 'customer said no'] };
const keep = { preserveScroll: true };

/** The next step while the customer still has to agree. Gives back null when nothing is to be agreed. */
export default function EstimateNext({ job, estimates, fallback }) {
    const { can } = useCan();
    const [dialog, setDialog] = useState(null);
    const open = estimates?.list.find((e) => e.open);
    const before = ['open', 'allocated', 'estimate_sent'].includes(job.status);
    if (!estimates?.on || (!open && !before)) return fallback;

    const mayAnswer = can('workshop.estimates.answer');
    const answer = mayAnswer && { label: 'Write down the answer', onClick: () => setDialog('answer') };
    const send = can('workshop.estimates.send') && { label: open?.status === 'sent' ? 'Send it again' : 'Send the estimate', onClick: () => setDialog('send') };
    return (
        <>
            {!open ? (
                <NextStep others={[can('workshop.estimates.agreed') && { label: 'Customer already agreed', onClick: () => setDialog('agreed') }]}>
                    look at the car, then add the labour and parts below. They become the estimate.
                </NextStep>
            ) : open.status === 'draft' ? (
                <NextStep main={send || null} others={[mayAnswer && { label: 'Customer is here: write down the answer', onClick: () => setDialog('answer') }]}>
                    {open.kind === 'extra' ? 'more work was found. Ask the customer first: ' : 'the estimate is '}<strong><MoneyDisplay amount={open.total} /></strong>.
                </NextStep>
            ) : (
                <NextStep main={answer || null} others={[send]}>
                    the customer has the {open.kind === 'extra' ? 'extra estimate' : 'estimate'} of <strong><MoneyDisplay amount={open.total} /></strong>. What did they say?
                </NextStep>
            )}
            {dialog === 'send' && can('documents.send.store') && <SendDialog kind="estimate" id={open.id} onPrint={() => setDialog('paper')} onClose={(done) => { setDialog(null); if (done) router.reload(); }} />}
            {(dialog === 'paper' || (dialog === 'send' && !can('documents.send.store'))) && <Send estimate={open} onClose={() => setDialog(null)} />}
            {dialog === 'answer' && <Answer job={job} estimate={open} fee={estimates.inspection_fee} onClose={() => setDialog(null)} />}
            {dialog === 'agreed' && <Agreed job={job} onClose={() => setDialog(null)} />}
        </>
    );
}

function Send({ estimate, onClose }) {
    const [via, setVia] = useState(estimate.whatsapp ? 'whatsapp' : 'print');
    const [busy, setBusy] = useState(false);
    const go = () => {
        window.open(via === 'whatsapp' ? estimate.whatsapp : route('workshop.estimates.print', estimate.id), '_blank', 'noopener');
        router.post(route('workshop.estimates.send', estimate.id), { via }, { ...keep, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: onClose });
    };
    return (
        <RecordDialog open onClose={onClose} title={`Send estimate ${estimate.number}`} processing={busy} onSubmit={go} submitLabel={via === 'whatsapp' ? 'Open WhatsApp' : 'Print'}
            description="After this the job waits for the customer.">
            <Pills label="How?" value={via} onPick={setVia} items={[estimate.whatsapp && ['whatsapp', 'WhatsApp'], ['print', 'On paper']].filter(Boolean)} />
            {!estimate.whatsapp && <p className="text-base text-slate-800">This customer has no phone number yet, so WhatsApp is not possible.</p>}
        </RecordDialog>
    );
}

function Answer({ job, estimate, fee, onClose }) {
    const choices = estimate.groups.filter((g) => g.key !== 'small');
    const form = useForm({ yes: choices.map((g) => g.key), name: job.customer?.name ?? '', via: estimate.status === 'sent' ? 'phone' : 'in_person', remind: true, description: '', priority: 'soon', inspection_fee: false });
    const { data, setData, errors } = form;
    const no = choices.filter((g) => !data.yes.includes(g.key));
    const nothing = data.yes.length === 0;
    const words = data.description || no.map((g) => g.name).join(', ').slice(0, 255);
    const flip = (key) => setData('yes', data.yes.includes(key) ? data.yes.filter((k) => k !== key) : [...data.yes, key]);

    function submit() {
        form.transform((d) => ({ yes: d.yes, name: d.name, via: d.via, inspection_fee: nothing && estimate.kind === 'first' && d.inspection_fee, advise: no.length > 0 && d.remind ? { description: words, priority: d.priority } : null }));
        form.post(route('workshop.estimates.answer', estimate.id), { ...keep, onSuccess: onClose });
    }
    return (
        <RecordDialog open onClose={onClose} size="lg" title="What did the customer say?" description="Untick what the customer does not want." processing={form.processing} onSubmit={submit}
            submitLabel={nothing ? 'Customer said no' : no.length ? 'Yes to what is ticked' : 'Customer said yes'}>
            <ul className="divide-y divide-slate-200 rounded-lg border border-slate-300">
                {choices.map((g) => (
                    <li key={g.key}><label className="flex min-h-12 items-center gap-3 px-4 py-2 text-base text-slate-900">
                        <input type="checkbox" checked={data.yes.includes(g.key)} onChange={() => flip(g.key)} className="h-5 w-5 rounded border-slate-400 text-orange-700" />
                        <span className="flex-1">{g.name}</span><span className="tabular-nums"><MoneyDisplay amount={g.incl} /></span>
                    </label></li>
                ))}
            </ul>
            {errors.estimate && <Notice tone="red">{errors.estimate}</Notice>}
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Who gave the answer?" error={errors.name}><input value={data.name} maxLength={100} onChange={(e) => setData('name', e.target.value)} className={input} /></Field>
                <div><span className="mb-1 block text-base font-medium text-slate-800">How?</span><Pills label="How?" value={data.via} onPick={(v) => setData('via', v)} items={VIA} /></div>
            </div>
            {no.length > 0 && (
                <div className="space-y-3 rounded-lg bg-slate-50 p-4">
                    <Tick checked={data.remind} onChange={(v) => setData('remind', v)}>Remember this work for the next visit</Tick>
                    {data.remind && <>
                        <Field label="What should we remember?" error={errors['advise.description']}><input value={data.description} placeholder={words} maxLength={255} onChange={(e) => setData('description', e.target.value)} className={input} /></Field>
                        <Pills label="How urgent?" value={data.priority} onPick={(v) => setData('priority', v)} items={PRIORITIES} />
                    </>}
                </div>
            )}
            {nothing && estimate.kind === 'first' && (fee
                ? <Tick checked={data.inspection_fee} onChange={(v) => setData('inspection_fee', v)}>Charge for looking at the car ({fee.name})</Tick>
                : <p className="text-base text-slate-800">The job is cancelled and the customer pays nothing.</p>)}
        </RecordDialog>
    );
}

function Tick({ checked, onChange, children }) {
    return <label className="flex min-h-11 items-center gap-3 text-base text-slate-900"><input type="checkbox" checked={checked} onChange={(e) => onChange(e.target.checked)} className="h-5 w-5 rounded border-slate-400 text-orange-700" />{children}</label>;
}

function Agreed({ job, onClose }) {
    const form = useForm({ name: job.customer?.name ?? '', limit: '' });
    return (
        <RecordDialog open onClose={onClose} title="The customer already agreed" description="No estimate is needed. The work can start." submitLabel="Write it down" processing={form.processing}
            onSubmit={() => form.post(route('workshop.estimates.agreed', job.id), { ...keep, onSuccess: onClose })}>
            <Field label="Who said yes?" error={form.errors.name ?? form.errors.estimate}><input autoFocus maxLength={100} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} className={input} /></Field>
            <Field label="Up to which amount? (may stay empty)" error={form.errors.limit} hint="Work that costs more waits until you have asked again."><input type="number" min="0.01" step="0.01" value={form.data.limit} onChange={(e) => form.setData('limit', e.target.value)} className={input} /></Field>
        </RecordDialog>
    );
}

/** Every estimate of the job, the open one with its lines to change. */
export function EstimateList({ job, estimates }) {
    const { can } = useCan();
    const [part, setPart] = useState(false);
    if (!estimates || (!estimates.on && estimates.list.length === 0)) return null;
    const canAdd = estimates.on && !['booked', 'completed', 'invoiced', 'closed', 'cancelled', 'no_show'].includes(job.status) && can('workshop.estimates.part');
    if (estimates.list.length === 0 && !canAdd) return null;

    return (
        <Card title="Estimate">
            {job.agreed && <p className="mb-3 text-base text-slate-800">{job.agreed.by} agreed without an estimate{job.agreed.limit !== null && <>, up to <MoneyDisplay amount={job.agreed.limit} /></>}.</p>}
            {estimates.list.length === 0 && !job.agreed && <p className="text-base text-slate-800">Nothing on it yet. Add labour, parts or a kit below.</p>}
            <div className="space-y-5">
                {estimates.list.map((e) => (
                    <section key={e.id} aria-label={`Estimate ${e.number}`}>
                        <div className="flex flex-wrap items-center gap-3">
                            <h3 className="font-mono text-base font-semibold text-slate-900">{e.number}</h3>
                            {e.kind === 'extra' && <span className="text-base text-slate-800">extra work</span>}
                            <StatusBadge status={LOOK[e.status][0]} label={LOOK[e.status][1]} />
                            <a href={route('workshop.estimates.print', e.id)} target="_blank" rel="noreferrer" className={`${quiet} ml-auto`}><Printer className="h-5 w-5" />Print</a>
                        </div>
                        {e.decided_by && <p className="mt-1 text-base text-slate-800">{e.decided_by} answered {SAID[e.decided_via]} on {day(e.decided_at)}.</p>}
                        {e.sent_at && e.open && <p className="mt-1 text-base text-slate-800">Sent on {day(e.sent_at)}.</p>}
                        <ul className="mt-2 divide-y divide-slate-200 border-y border-slate-200">
                            {e.groups.map((g) => (
                                <li key={g.key} className="flex min-h-11 items-center gap-3 py-1 text-base text-slate-900">
                                    <span className={`flex-1 ${g.no ? 'line-through' : ''}`}>{g.name}</span>{g.no && <span className="text-slate-700">not wanted</span>}
                                    <span className="tabular-nums"><MoneyDisplay amount={g.incl} /></span>
                                    {e.open && can('workshop.estimates.line') && g.key !== 'small' && (
                                        <button type="button" aria-label={`Take off ${g.name}`} className="rounded p-2 text-slate-700 hover:text-red-700"
                                            onClick={() => router.delete(route('workshop.estimates.line', [e.id, g.parts.length ? 'part' : 'labour', g.parts[0] ?? g.labours[0]]), keep)}><Trash2 className="h-5 w-5" /></button>
                                    )}
                                </li>
                            ))}
                            <li className="flex justify-between py-2 text-base font-semibold text-slate-900"><span>Total</span><MoneyDisplay amount={e.total} /></li>
                            {e.status === 'part_approved' && <li className="flex justify-between py-2 text-base text-slate-900"><span>The customer agreed to</span><MoneyDisplay amount={e.approved} /></li>}
                        </ul>
                    </section>
                ))}
            </div>
            {estimates.ask_above !== null && job.status !== 'invoiced' && <p className="mt-3 text-base text-slate-800">Work above <MoneyDisplay amount={estimates.ask_above} /> on this job waits until the customer says yes.</p>}
            {canAdd && <button type="button" onClick={() => setPart(true)} className={`${quiet} mt-4`}><FileText className="h-5 w-5" />Add a part that is not on our list</button>}
            {part && <Unlisted job={job} onClose={() => setPart(false)} />}
        </Card>
    );
}

function Unlisted({ job, onClose }) {
    const form = useForm({ description: '', qty: 1, unit_price: '' });
    const { data, setData, errors } = form;
    return (
        <RecordDialog open onClose={onClose} title="A part for the estimate" description="You buy it after the customer says yes." submitLabel="Add to the estimate" processing={form.processing} dirty={!!data.description}
            onSubmit={() => form.post(route('workshop.estimates.part', job.id), { ...keep, onSuccess: onClose })}>
            <Field label="Which part?" error={errors.description ?? errors.estimate}><input autoFocus maxLength={255} value={data.description} onChange={(e) => setData('description', e.target.value)} className={input} /></Field>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="How many?" error={errors.qty}><input type="number" min="0.01" step="0.01" value={data.qty} onChange={(e) => setData('qty', e.target.value)} className={input} /></Field>
                <Field label="Price for one, before VAT" error={errors.unit_price}><input type="number" min="0" step="0.01" value={data.unit_price} onChange={(e) => setData('unit_price', e.target.value)} className={input} /></Field>
            </div>
        </RecordDialog>
    );
}

/** Work the owner of the car was told about and that is not done yet. With a job: put it on this job. */
export function AdvisedWork({ advised = [], job = null, editable = true }) {
    const { can } = useCan();
    const [writing, setWriting] = useState(false);
    const mayWrite = job?.vehicle && editable && can('workshop.advised.store');
    if (advised.length === 0 && !mayWrite) return null;
    return (
        <Card title="Work for later">
            {advised.length === 0 && <p className="text-base text-slate-800">Did you see something that is not done now? Write it down for the next visit.</p>}
            <ul className="divide-y divide-slate-200">
                {advised.map((w) => (
                    <li key={w.id} className="flex flex-wrap items-center gap-3 py-3 text-base text-slate-900">
                        <span className="min-w-0 flex-1 basis-60">{w.description}<span className={`block text-sm ${w.priority === 'safety' ? 'font-medium text-red-800' : 'text-slate-700'}`}>{w.says} · seen on {day(w.date)}{w.amount > 0 && <> · about <MoneyDisplay amount={w.amount} /></>}</span></span>
                        {job && editable && w.job_id !== job.id && can('workshop.advised.take-up') && <button type="button" onClick={() => router.post(route('workshop.advised.take-up', [job.id, w.id]), {}, keep)} className={quiet}><Wrench className="h-5 w-5" />Do it now</button>}
                        {can('workshop.advised.drop') && <button type="button" onClick={() => router.delete(route('workshop.advised.drop', w.id), keep)} className={quiet}>Not needed</button>}
                    </li>
                ))}
            </ul>
            {mayWrite && <button type="button" onClick={() => setWriting(true)} className={`${quiet} mt-3`}>Write down work for later</button>}
            {writing && <Advise job={job} onClose={() => setWriting(false)} />}
        </Card>
    );
}

function Advise({ job, onClose }) {
    const form = useForm({ description: '', priority: 'soon', amount_incl: '' });
    const { data, setData, errors } = form;
    return (
        <RecordDialog open onClose={onClose} title="Work for later" description="It shows the next time this car is here." submitLabel="Write it down" processing={form.processing} dirty={!!data.description}
            onSubmit={() => form.post(route('workshop.advised.store', job.id), { ...keep, onSuccess: onClose })}>
            <Field label="What must be done?" error={errors.description ?? errors.advise}><input autoFocus maxLength={255} value={data.description} onChange={(e) => setData('description', e.target.value)} className={input} /></Field>
            <Pills label="How urgent?" value={data.priority} onPick={(v) => setData('priority', v)} items={PRIORITIES} />
            <Field label="About how much? (may stay empty)" error={errors.amount_incl}><input type="number" min="0" step="0.01" value={data.amount_incl} onChange={(e) => setData('amount_incl', e.target.value)} className={input} /></Field>
        </RecordDialog>
    );
}

/** Money paid before the invoice. */
export function Deposits({ job, editable, error }) {
    const { can } = useCan();
    const [asking, setAsking] = useState(false);
    const [amount, setAmount] = useState('');
    const [paying, setPaying] = useState(false);
    const [back, setBack] = useState(null);
    const mayTake = editable && job.customer && can('workshop.deposits.store');
    const count = job.deposits.length;
    useEffect(() => { setPaying(false); setAmount(''); }, [count]);
    if (count === 0 && !mayTake) return null;
    return (
        <Card title="Deposit">
            {error && <Notice tone="red">{error}</Notice>}
            {count === 0 && <p className="text-base text-slate-800">Nothing paid yet.</p>}
            <ul className="divide-y divide-slate-200">
                {job.deposits.map((d) => (
                    <li key={d.id} className="flex flex-wrap items-center gap-3 py-3 text-base text-slate-900">
                        <span className="flex-1"><MoneyDisplay amount={d.amount} /><span className="block text-sm text-slate-700">{d.paid.name} · {day(d.date)} · {{ held: 'held for this job', used: 'on the invoice', given_back: 'given back' }[d.state]}</span></span>
                        {d.state === 'held' && editable && can('workshop.deposits.give-back') && <button type="button" onClick={() => setBack(d)} className={quiet}>Give back</button>}
                    </li>
                ))}
            </ul>
            {mayTake && <button type="button" onClick={() => setAsking(true)} className={`${quiet} mt-3`}><Banknote className="h-5 w-5" />Take a deposit</button>}
            <RecordDialog open={asking} onClose={() => setAsking(false)} title="Take a deposit" description="We hold it for this job. It comes off the invoice." submitLabel="Next: how is it paid?" submitDisabled={!(Number(amount) > 0)}
                onSubmit={() => { setAsking(false); setPaying(true); }}>
                <Field label="How much?"><input autoFocus type="number" min="0.01" step="0.01" value={amount} onChange={(e) => setAmount(e.target.value)} className={input} /></Field>
            </RecordDialog>
            <PaymentDialog open={paying} onClose={() => setPaying(false)} title={`Deposit for ${job.job_number}`} subtitle={job.customer?.name} total={Number(amount) || 0} submitTo={route('workshop.deposits.store', job.id)} submitLabel="Take the deposit" />
            <ConfirmDialog open={!!back} title="Give the deposit back?" message="The money goes back the way it came: out of the till or the bank." confirmLabel="Give it back" cancelLabel="Keep it"
                onConfirm={() => router.post(route('workshop.deposits.give-back', back.id), {}, { ...keep, onFinish: () => setBack(null) })} onCancel={() => setBack(null)} />
        </Card>
    );
}
