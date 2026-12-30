import { useCan, useFeatures, VatOnly } from '@/lib/can';
import { useEffect, useRef, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Search, Trash2, Wrench, PackagePlus, AlertTriangle, Receipt, ShieldCheck, ClipboardCheck } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/workshop';
import MoneyDisplay from '@/Components/MoneyDisplay';
import StatusBadge from '@/Components/StatusBadge';
import KitDialog from '@/Components/Kits/KitDialog';
import EntityLink from '@/Components/EntityLink';
import CarPicker from '@/Components/CarPicker';
import ConfirmDialog from '@/Components/ConfirmDialog';
import NextStep from '@/Components/NextStep';
import PaymentDialog from '@/Components/Sales/PaymentDialog';
import RelatedLinks from '@/Components/RelatedLinks';
import RecordDialog from '@/Components/RecordDialog';
import FormField from '@/Components/FormField';
import JobChecks, { CheckIn, Collected, FinalCheck, Papers } from '@/Components/Workshop/JobChecks';
import OutsideWork, { OutsideBill, Payer } from '@/Components/Workshop/OutsideWork';
import { AddService, Findings, InspectionTab, JobHistory, TeamTab } from '@/Components/Workshop/Inspections';
import JobNotes from '@/Components/Workshop/JobNotes';
import BuyForJob from '@/Components/Workshop/BuyForJob';
import { Notice, input, quiet } from '@/Components/Workshop/kit';
import { place } from '@/lib/local';
import EstimateNext, { AdvisedWork, Deposits, EstimateList } from '@/Components/Workshop/Estimates';
import JobQuestions, { FreeOfCharge, Kilometres } from '@/Components/Workshop/JobQuestions';
import Select from '@/Components/Select';
import FindRows from '@/Components/FindRows';

const money = (n) => Number(n || 0).toFixed(2);
const small = 'rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-900 hover:bg-slate-50';

export default function JobShow({ job, labourCodes, technicians, makes, carKits = [], vatRate, storeroom = false, estimates = null, advised = [], notes = [], checks = null, inspections = [], findings = [], history = [], choices }) {
    const { errors } = usePage().props;
    const { can } = useCan();
    const [cancelOpen, setCancelOpen] = useState(false);
    const [free, setFree] = useState(false);
    const [checking, setChecking] = useState(null); // in, final or collected
    const move = (status) => router.post(route('workshop.jobs.transition', job.id), { status }, { preserveScroll: true, onFinish: () => setCancelOpen(false) });
    const over = ['invoiced', 'closed', 'cancelled', 'no_show'].includes(job.status);
    const editable = !over && job.status !== 'booked';
    const tabs = [
        ['overview', 'Overview'], ['inspection', 'Inspection', inspections.filter((i) => !i.finished).length], ['diagnosis', 'Diagnosis', findings.filter((f) => f.state === 'open').length], ['quotations', 'Quotations & Approvals', estimates?.list.filter((e) => e.open).length],
        ['tasks', 'Tasks & Labour', job.labours.filter((l) => !l.outside_by).length], ['parts', 'Parts & Materials', job.parts.length], ['technicians', 'Technicians'], ['external', 'External Services', job.labours.filter((l) => l.outside_by).length],
        ['quality', 'Quality Control'], ['financials', 'Financials'], ['documents', 'Documents'], ['history', 'Activity History'],
    ];
    // The open tab stands in the address, so that a list can open the right one and Back returns to it.
    const asked = new URLSearchParams(usePage().url.split('?')[1] ?? '').get('tab');
    const [tab, setTab] = useState(tabs.some(([k]) => k === asked) ? asked : 'overview');
    const openTab = (key) => { setTab(key); router.replace({ url: route('workshop.jobs.show', { job: job.id, tab: key }), preserveState: true, preserveScroll: true }); };
    useEffect(() => { if (asked && asked !== tab && tabs.some(([k]) => k === asked)) setTab(asked); }, [asked]);
    // Work has begun: the technician may want to ask first, whatever the amount.
    const mayAsk = !!estimates?.on && !['open', 'allocated', 'estimate_sent', 'completed'].includes(job.status) && editable;

    return (
        <ModuleLayout navConfig={navConfig} title={job.job_number}
            breadcrumbs={[
                { label: 'Workshop', href: route('modules.show', 'workshop') },
                { label: 'Job Cards', href: route('workshop.jobs.index') },
                { label: job.job_number },
            ]}>
            <Head title={job.job_number} />

            {(errors.status || (!checking && errors.check) || errors.payer || errors.part || errors.invoice || errors.estimate || errors.advise) && (
                <div className="mb-4 flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                    <AlertTriangle className="w-4 h-4 mt-0.5 shrink-0" /><span>{errors.status || errors.check || errors.payer || errors.part || errors.invoice || errors.estimate || errors.advise}</span>
                </div>
            )}

            <div className="space-y-3">
                <JobQuestions job={job} />
                {checks?.on && !checks.in && job.vehicle && job.customer && editable && job.status !== 'completed' && can('workshop.checks.in') && (
                    <Notice tone="sky" actions={<button type="button" className={quiet} onClick={() => setChecking('in')}><ClipboardCheck className="h-5 w-5" />Check the car in</button>}>Write down what is in the car and any scratches, with the customer beside you.</Notice>
                )}
                {job.vehicle && job.customer ? <EstimateNext job={job} estimates={estimates} fallback={<JobNext job={job} makes={makes} move={move} checks={checks} onCheck={setChecking} onTab={openTab} />} /> : <JobNext job={job} makes={makes} move={move} checks={checks} onCheck={setChecking} onTab={openTab} />}
            </div>

            {/* Who and what: always in sight, whichever tab is open */}
            <div className="mt-5 rounded-xl border border-slate-200 bg-white p-5">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div className="flex items-center gap-3">
                            <h1 className="text-xl font-semibold text-slate-900">{job.job_number}</h1>
                            <StatusBadge status={job.status} label={{ open: 'new', approved: 'customer said yes' }[job.status]} />
                            {job.collected && <StatusBadge status="closed" label="car collected" />}
                        </div>
                        <p className="mt-1 text-base text-slate-700">
                            {job.vehicle ? (
                                <>
                                    <EntityLink type="vehicle" id={job.vehicle.id} label={job.vehicle.registration} mono className="font-semibold" />
                                    {(job.vehicle.make || job.vehicle.model) && <> <EntityLink type="model" id={job.vehicle.model_id} label={[job.vehicle.make, job.vehicle.model].filter(Boolean).join(' ')} muted /></>}
                                </>
                            ) : 'No car'}
                            {' · '}{job.customer ? <EntityLink type="customer" id={job.customer.id} label={job.customer.name} className="font-medium" /> : 'No customer'}
                            {' · '}{job.technician ? <EntityLink type="technician" id={job.technician.id} label={job.technician.name} className="font-medium" /> : 'No technician yet'}
                            {job.bay && ` · ${job.bay}`}
                        </p>
                    </div>
                    {job.invoice && (
                        <Link href={route('sales.invoices.show', job.invoice.id)} className="inline-flex min-h-10 items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 text-sm font-medium text-slate-800 hover:bg-slate-50">
                            <Receipt className="h-4 w-4" /> <span className="font-mono">{job.invoice.document_number}</span>
                        </Link>
                    )}
                </div>
            </div>

            <div role="tablist" aria-label="Parts of this job" className="mt-4 flex flex-wrap gap-1 border-b border-slate-300">
                {tabs.map(([key, label, count]) => (
                    <button key={key} type="button" role="tab" id={`tab-${key}`} aria-selected={tab === key} aria-controls="job-tab" onClick={() => openTab(key)}
                        className="min-h-11 rounded-t-lg px-3 text-sm font-medium text-slate-700 outline-none hover:bg-white focus-visible:ring-2 focus-visible:ring-orange-400 aria-selected:border-b-2 aria-selected:border-orange-700 aria-selected:bg-white aria-selected:font-semibold aria-selected:text-slate-900">
                        {label}{count > 0 && <span className="ml-1.5 rounded-full bg-slate-200 px-1.5 text-xs tabular-nums text-slate-800">{count}</span>}
                    </button>
                ))}
            </div>

            <div role="tabpanel" id="job-tab" aria-labelledby={`tab-${tab}`} className="mt-5 max-w-5xl space-y-6">
                {tab === 'overview' && (
                    <>
                        <div className="rounded-xl border border-slate-200 bg-white p-5">
                            <h2 className="text-lg font-semibold text-slate-900">What the customer said</h2>
                            <p className="mt-1 whitespace-pre-line text-base text-slate-800">{job.reported_fault || 'Nothing is written down.'}</p>
                            {job.work_done && <p className="mt-3 text-base text-slate-800"><strong className="font-semibold">Work done: </strong>{job.work_done}</p>}
                            {job.promised_at && <p className="mt-3 text-base text-slate-800"><strong className="font-semibold">Promised: </strong>{new Date(job.promised_at.replace(' ', 'T')).toLocaleString(place(), { weekday: 'long', day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' })}</p>}
                            <Payer job={job} editable={!over} />
                            <div className="mt-3 space-y-1"><Kilometres job={job} editable={editable && can('workshop.jobs.update')} /></div>
                            {editable && (
                                <div className="mt-4 flex flex-wrap items-center gap-3 border-t border-slate-200 pt-4">
                                    {!job.no_charge_reason && can('workshop.jobs.no-charge') && <button type="button" onClick={() => setFree(true)} className="min-h-10 rounded-lg px-3 text-sm font-medium text-slate-700 hover:bg-slate-100">Free of charge</button>}
                                    {job.next_statuses.includes('cancelled') && <button type="button" onClick={() => setCancelOpen(true)} className="min-h-10 rounded-lg px-3 text-sm font-medium text-red-700 hover:bg-red-50">Cancel this job</button>}
                                </div>
                            )}
                        </div>
                        <JobConnections job={job} />
                    </>
                )}
                {tab === 'inspection' && <InspectionTab job={job} inspections={inspections} choices={choices} technicians={technicians} editable={editable} />}
                {tab === 'diagnosis' && (
                    <>
                        <Findings job={job} findings={findings} choices={choices} labourCodes={labourCodes} editable={editable} />
                        <JobNotes notes={notes} job={job} editable={editable} />
                        <AdvisedWork advised={advised} job={job} editable={editable} />
                    </>
                )}
                {tab === 'quotations' && (
                    <>
                        {!estimates?.list.length && <p className="rounded-xl border border-slate-200 bg-white p-5 text-base text-slate-800">{estimates?.on ? 'There is no quotation yet. Add the work and the parts: they come on the quotation by themselves.' : 'This job has no quotation. Quotations are switched on under My business, Business Capabilities.'}</p>}
                        {job.agreed && <p className="rounded-xl border border-slate-200 bg-white p-5 text-base text-slate-800">{job.agreed.by} agreed without a quotation{job.agreed.limit !== null && <>, up to <MoneyDisplay amount={job.agreed.limit} /></>}.</p>}
                        <EstimateList job={job} estimates={estimates} />
                    </>
                )}
                {tab === 'tasks' && <><AddService job={job} services={choices.services} editable={editable} /><LabourSection job={job} labourCodes={labourCodes} editable={editable} mayAsk={mayAsk} /></>}
                {tab === 'parts' && <PartsSection mayAsk={mayAsk} storeroom={storeroom} job={job} editable={editable} carKits={carKits} vatRate={vatRate} />}
                {tab === 'technicians' && <TeamTab job={job} technicians={technicians} bays={choices.bays} editable={editable} />}
                {tab === 'external' && <LabourSection outside job={job} labourCodes={labourCodes} providers={choices.providers} editable={editable} mayAsk={mayAsk} />}
                {tab === 'quality' && (
                    <>
                        <QualityState job={job} checks={checks} />
                        <JobChecks checks={checks} />
                        {job.warranty_claims.length > 0 && <WarrantySection claims={job.warranty_claims} />}
                    </>
                )}
                {tab === 'financials' && (
                    <>
                        <CostingPanel costing={job.costing} />
                        {job.invoice && <p className="rounded-xl border border-slate-200 bg-white p-5 text-base text-slate-800">Invoice <EntityLink type="invoice" id={job.invoice.id} label={job.invoice.document_number} mono />: {job.owing > 0 ? <><MoneyDisplay amount={job.owing} className="font-semibold" /> is still to be paid. {can('finance.receipts.create') && <Link href={route('finance.receipts.create', { customer_id: job.payer?.id })} className="font-medium text-orange-800 underline underline-offset-2">Record the payment</Link>}</> : 'paid.'}</p>}
                        <Deposits job={job} editable={!over} error={errors.deposit} />
                        {job.is_invoiceable && <InvoicePanel job={job} />}
                    </>
                )}
                {tab === 'documents' && (
                    <>
                        <Papers job={job} checks={checks} />
                        {estimates?.list.length > 0 && can('workshop.estimates.print') && <LinkCard title="Quotations" links={estimates.list.map((e) => [e.number, route('workshop.estimates.print', e.id), true])} />}
                        {job.invoice && <LinkCard title="Invoice" links={[[job.invoice.document_number, route('sales.invoices.show', job.invoice.id)]]} />}
                        {notes.length > 0 && <p className="text-base text-slate-700">Photos are under Diagnosis.</p>}
                    </>
                )}
                {tab === 'history' && <JobHistory history={history} />}
            </div>

            {checking === 'in' && <CheckIn job={job} checks={checks} onClose={() => setChecking(null)} />}
            {checking === 'final' && <FinalCheck job={job} checks={checks} onClose={() => setChecking(null)} />}
            {checking === 'collected' && <Collected job={job} onClose={() => setChecking(null)} />}
            {free && <FreeOfCharge job={job} onClose={() => setFree(false)} />}
            <ConfirmDialog
                open={cancelOpen}
                title={`Cancel ${job.job_number}?`}
                message="No more work can be added to a cancelled job. Return any parts to the shelf first."
                confirmLabel="Cancel job"
                cancelLabel="Keep job"
                destructive
                onConfirm={() => move('cancelled')}
                onCancel={() => setCancelOpen(false)}
            />
        </ModuleLayout>
    );
}

const WAITING = [['awaiting_parts', 'For parts'], ['awaiting_customer', 'For the customer'], ['on_hold', 'Other reason']];

/** The one thing to do next on this job. The stored steps (JobCard::FLOW) stay; the screen shows only what matters now. */
/** The car is not here yet: the work is changed on Bookings. */
function BookedNext({ job }) {
    const { can } = useCan();
    const at = new Date(job.booked_for).toLocaleString(place(), { weekday: 'long', day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' });
    return (
        <NextStep main={can('workshop.bookings.here') ? { label: 'Car is here', icon: Wrench, onClick: () => router.post(route('workshop.bookings.here', job.id)) } : undefined}
            others={can('workshop.bookings.index') ? [{ label: 'Open the diary', href: route('workshop.bookings.index', { day: job.booked_for.slice(0, 10) }) }] : []}>
            this car is booked for <strong>{at}</strong>.
        </NextStep>
    );
}

function JobNext({ job, makes, move, checks, onCheck, onTab }) {
    const { can: may } = useCan();
    const mustCheck = checks?.on && checks.final_items.length > 0;
    const finished = mustCheck ? (may('workshop.checks.final') ? { label: 'Final check', icon: ClipboardCheck, onClick: () => onCheck('final') } : undefined) : { label: 'Job finished', onClick: () => move('completed') };
    const collect = !job.collected && ['invoiced', 'closed'].includes(job.status) && may('workshop.handover.store') ? { label: 'Car collected', onClick: () => onCheck('collected') } : null;
    const [waiting, setWaiting] = useState(false);
    const [car, setCar] = useState(null);
    const can = (s) => job.next_statuses.includes(s);

    if (job.booked_for) return <BookedNext job={job} />;
    if (['open', 'allocated', 'approved'].includes(job.status)) {
        if (!job.vehicle || !job.customer) {
            return (
                <div className="space-y-3 rounded-xl border border-orange-200 bg-orange-50 px-5 py-4">
                    <p className="text-base text-slate-800"><strong className="font-semibold">Next: </strong>choose the car for this job.</p>
                    <div className="max-w-2xl rounded-lg bg-white p-3"><CarPicker value={car} makes={makes} onChange={(v) => {
                        setCar(v);
                        if (v) router.patch(route('workshop.jobs.update', job.id), { vehicle_id: v.id, customer_id: v.customer_id }, { preserveScroll: true });
                    }} /></div>
                </div>
            );
        }
        return <NextStep main={{ label: 'Start job', icon: Wrench, onClick: () => move('in_progress') }}>{job.technician ? 'start the job when work begins.' : 'choose a technician under Technicians, then start the job.'}</NextStep>;
    }
    if (job.status === 'in_progress') {
        return (
            <NextStep
                main={finished}
                others={waiting
                    ? WAITING.map(([status, label]) => ({ label, onClick: () => { setWaiting(false); move(status); } }))
                    : [{ label: 'Send to quality control', onClick: () => move('quality_check') }, { label: 'Work must wait', onClick: () => setWaiting(true) }]}
            >
                {waiting ? 'what is the job waiting for?' : 'add what was done under Tasks & Labour and Parts & Materials. When the work is done, press ' + (mustCheck ? 'Final check.' : 'Job finished.')}
            </NextStep>
        );
    }
    if (job.status === 'quality_check') return <NextStep main={finished} others={[{ label: 'More work needed', onClick: () => move('in_progress') }]}>{mustCheck ? 'the technician is done. Check the car before it leaves.' : 'check the work.'}</NextStep>;
    if (can('in_progress')) return <NextStep main={{ label: 'Carry on with job', icon: Wrench, onClick: () => move('in_progress') }}>carry on when the job can continue.</NextStep>;
    if (job.status === 'completed' && job.no_charge_reason) return <NextStep main={{ label: 'Close the job', onClick: () => move('closed') }}>give the car back. The customer pays nothing.</NextStep>;
    if (job.is_invoiceable) return <NextStep main={{ label: 'Check and invoice', icon: Receipt, onClick: () => onTab('financials') }}>check the total, then make the invoice. The customer pays <strong><MoneyDisplay amount={job.invoice_total} /></strong>.</NextStep>;
    if (job.status === 'closed' && !job.invoice && collect) return <NextStep main={collect}>give the car back.</NextStep>;
    if (job.invoice) return <NextStep done others={[collect]} main={{ label: 'Open invoice', icon: Receipt, href: route('sales.invoices.show', job.invoice.id) }}>This job is finished and invoiced.</NextStep>;
    return null;
}

function AskFirst({ checked, onChange }) {
    return <label className="flex min-h-11 items-center gap-2 text-sm text-slate-800"><input type="checkbox" checked={checked} onChange={(e) => onChange(e.target.checked)} className="h-4 w-4 rounded border-slate-400 text-orange-700" /> Ask the customer first</label>;
}

/** The state of the check in words: also for a workshop that uses no checklist. */
function QualityState({ job, checks }) {
    const say = job.status === 'quality_check' ? 'The work is done and waits for a check. Say above whether it passed or needs more work.'
        : ['completed', 'invoiced', 'closed'].includes(job.status) ? 'The car passed.' : 'The work is not finished yet. When it is, send the car to quality control with the button above.';
    return (
        <div className="rounded-xl border border-slate-200 bg-white p-5 text-base text-slate-800">
            <h2 className="mb-1 text-lg font-semibold text-slate-900">Quality Control</h2>
            <p>{say}</p>
            {job.comeback_of && <p className="mt-2">This car came back: job <EntityLink type="job" id={job.comeback_of.id} label={job.comeback_of.job_number} mono /> is put right here.</p>}
            {!checks?.on && <p className="mt-2 text-slate-700">Do you want a list to go through? Switch it on under My business, Business Capabilities.</p>}
            {job.collected && <p className="mt-2">Handed over to {job.collected.by} on {new Date(job.collected.at).toLocaleDateString(place())}{job.collected.returned && `, with ${job.collected.returned}`}.</p>}
        </div>
    );
}

function LinkCard({ title, links }) {
    return (
        <div className="rounded-xl border border-slate-200 bg-white p-5"><h2 className="mb-3 text-lg font-semibold text-slate-900">{title}</h2>
            <div className="flex flex-wrap gap-2">{links.map(([label, href, paper]) => (paper ? <a key={label} href={href} target="_blank" rel="noreferrer" className={quiet}>{label}</a> : <Link key={label} href={href} className={quiet}>{label}</Link>))}</div></div>
    );
}

/** The tasks of our own people, or (outside) the work of other businesses. */
function LabourSection({ job, labourCodes, editable, mayAsk, outside: others = false, providers = [] }) {
    const lines = job.labours.filter((l) => !!l.outside_by === others);
    const { can } = useCan();
    const [outside, setOutside] = useState(false);
    const [bill, setBill] = useState(null);
    const { data, setData, post, processing, reset } = useForm({ labour_code_id: '', description: '', hours: '', rate: '', is_warranty: false, ask: false });

    function onCode(id) {
        const c = labourCodes.find((x) => String(x.id) === String(id));
        setData((d) => ({ ...d, labour_code_id: id, description: c?.description ?? d.description, hours: c?.standard_hours ?? d.hours, rate: c?.default_rate ?? d.rate }));
    }
    function submit(e) { e.preventDefault(); post(route('workshop.jobs.labour.store', job.id), { preserveScroll: true, onSuccess: () => reset() }); }

    return (
        <div className="rounded-xl border border-slate-100 bg-white overflow-hidden">
            <div className="px-4 py-2.5 border-b border-slate-100 flex items-center gap-2"><Wrench className="w-4 h-4 text-slate-600" /><h2 className="text-base font-semibold text-slate-900">{others ? 'External Services' : 'Labour'}</h2></div>
            {lines.length === 0 && <p className="p-4 text-base text-slate-700">{others ? 'No other business works on this job.' : 'No labour yet.'}</p>}
            {lines.length > 0 && (
                <FindRows><table className="w-full text-sm">
                    <tbody className="divide-y divide-slate-50">
                        {lines.map((l) => (
                            <tr key={l.id}>
                                <td className="px-4 py-2">
                                    <span className="text-slate-700">{l.description}</span>
                                    {l.code && <Link href={route('workshop.labour.index')} onClick={(e) => e.stopPropagation()} className="ml-2 font-mono text-xs text-slate-600 hover:text-orange-600 hover:underline" title="Labour prices">{l.code}</Link>}
                                    {l.is_warranty && <span className="ml-2 rounded bg-purple-50 px-1.5 text-xs font-semibold uppercase text-purple-600">warranty</span>}
                                    {l.outside_by ? (
                                        <span className="block text-sm text-slate-700">{l.supplier_id ? <EntityLink type="supplier" id={l.supplier_id} label={l.outside_by} /> : l.outside_by} does this · {l.bill ? <EntityLink type="expense" id={l.bill.id} label={`bill ${l.bill.number}`} /> : <>their bill has not come{can('workshop.outside.bill') && <button type="button" onClick={() => setBill(l)} className="ml-2 min-h-11 font-medium text-orange-800 underline underline-offset-2">Bill came</button>}</>}</span>
                                    ) : <span className="block text-xs text-slate-600">
                                        {l.hours}h @ {money(l.rate)}{l.kit_name && ` · ${l.kit_name}`}
                                        {l.technician && <> · <EntityLink type="technician" id={l.technician_id} label={l.technician} muted className="text-xs" /></>}
                                    </span>}
                                </td>
                                <td className="px-2 py-2 text-right tabular-nums font-medium text-slate-700">{money(l.line_total)}</td>
                                <td className="px-3 py-2 text-right w-9">
                                    {editable && <button onClick={() => router.delete(route('workshop.jobs.labour.destroy', [job.id, l.id]), { preserveScroll: true })} aria-label="Remove" className="p-1 text-slate-500 hover:text-red-600"><Trash2 className="w-4 h-4" /></button>}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table></FindRows>
            )}
            {editable && !others && (
                <form onSubmit={submit} className="flex flex-wrap items-end gap-2 p-3 bg-slate-50/60 border-t border-slate-100">
                    <Select value={data.labour_code_id} onChange={(e) => onCode(e.target.value)} aria-label="Type of work" className="max-w-56 rounded border border-slate-300 px-2 py-1.5 text-sm">
                        <option value="">Other work…</option>
                        {labourCodes.map((c) => <option key={c.id} value={c.id}>{c.description}</option>)}
                    </Select>
                    <input value={data.description} onChange={(e) => setData('description', e.target.value)} placeholder="Description" aria-label="Description" className="flex-1 min-w-[8rem] rounded border border-slate-300 px-2 py-1.5 text-sm" />
                    <input type="number" step="0.1" min="0" value={data.hours} onChange={(e) => setData('hours', e.target.value)} placeholder="Hours" aria-label="Hours" className="w-20 rounded border border-slate-300 px-2 py-1.5 text-sm text-right" />
                    <input type="number" step="0.01" min="0" value={data.rate} onChange={(e) => setData('rate', e.target.value)} placeholder="Price/hr" aria-label="Rate" className="w-24 rounded border border-slate-300 px-2 py-1.5 text-sm text-right" />
                    <label className="flex items-center gap-1 text-xs text-slate-500"><input type="checkbox" checked={data.is_warranty} onChange={(e) => setData('is_warranty', e.target.checked)} className="rounded border-slate-300 text-orange-600" /> Warranty</label>
                    {mayAsk && <AskFirst checked={data.ask} onChange={(v) => setData('ask', v)} />}
                    <button type="submit" disabled={processing || !data.hours} className="rounded-lg bg-orange-700 px-3 py-1.5 text-sm font-medium text-white hover:bg-orange-800 disabled:opacity-40">Add</button>
                </form>
            )}
            {others && editable && can('workshop.outside.store') && <div className="border-t border-slate-100 p-3"><button type="button" onClick={() => setOutside(true)} className={small}>Another business does it</button></div>}
            {outside && <OutsideWork job={job} providers={providers} mayAsk={mayAsk} onClose={() => setOutside(false)} />}
            {bill && <OutsideBill line={bill} job={job} onClose={() => setBill(null)} />}
        </div>
    );
}

function PartsSection({ job, editable, carKits, vatRate, storeroom, mayAsk }) {
    const { can } = useCan();
    const { has } = useFeatures();
    const shelves = has('stock.shelves');
    const estimatesFirst = has('workshop.estimates') && !job.no_charge_reason;
    const [buy, setBuy] = useState(null); // null: closed; {}: something new; a line: that part
    const [bring, setBring] = useState(false);
    const [fitting, setFitting] = useState(null);
    const act = (name, line, data = {}) => router.post(route(name, line.id), data, { preserveScroll: true });
    const [kit, setKit] = useState(null);
    const [adding, setAdding] = useState(false);
    const [foundKits, setFoundKits] = useState([]);
    const kitsHere = can('workshop.jobs.kits.store') && can('sales.kits.lookup');
    const [query, setQuery] = useState('');
    const [results, setResults] = useState([]);
    const [picked, setPicked] = useState(null);
    const { data, setData, post, processing, reset } = useForm({ part_id: '', qty: 1, unit_price: '', is_warranty: false, ask: false });
    const timer = useRef(null);

    useEffect(() => {
        clearTimeout(timer.current);
        if (query.trim().length < 2) { setResults([]); setFoundKits([]); return; }
        timer.current = setTimeout(async () => {
            try {
                const res = await fetch(route('workshop.jobs.part-lookup') + '?' + new URLSearchParams({ q: query, branch_id: job.branch_id ?? '', job_id: job.id }), { headers: { Accept: 'application/json' } });
                setResults((await res.json()).parts ?? []);
                if (kitsHere) setFoundKits((await window.axios.get(route('sales.kits.lookup', { q: query, customer_id: job.customer?.id }))).data.kits ?? []);
            } catch { /* keep */ }
        }, 200);
        return () => clearTimeout(timer.current);
    }, [query]);

    function pick(p) {
        setPicked(p); setData((d) => ({ ...d, part_id: p.id, unit_price: p.price > 0 ? Number(p.price).toFixed(2) : '' }));
        setQuery(''); setResults([]); setFitting(null);
    }
    async function showFitting() {
        try { setFitting((await window.axios.get(route('workshop.jobs.part-lookup', { fitting: 1, branch_id: job.branch_id, job_id: job.id }))).data.parts ?? []); } catch { setFitting([]); }
    }
    function submit(e) {
        e.preventDefault();
        post(route('workshop.jobs.parts.store', job.id), { preserveScroll: true, onSuccess: () => { reset(); setPicked(null); } });
    }

    return (
        <div className="rounded-xl border border-slate-100 bg-white overflow-hidden">
            <div className="px-4 py-2.5 border-b border-slate-100 flex items-center gap-2"><PackagePlus className="w-4 h-4 text-slate-600" /><h2 className="text-base font-semibold text-slate-900">Parts</h2></div>
            {job.parts.length > 0 && (
                <FindRows><table className="w-full text-sm">
                    <tbody className="divide-y divide-slate-50">
                        {job.parts.map((p) => (
                            <tr key={p.id} className={['returned', 'not_needed'].includes(p.status) ? 'opacity-60' : ''}>
                                <td className="px-4 py-2">
                                    <span className="block text-base text-slate-900">{p.description}</span>
                                    {p.part_id && <EntityLink type="part" id={p.part_id} label={p.part_number} mono />}
                                    {p.is_warranty && <span className="ml-2 rounded bg-purple-50 px-1.5 text-xs font-semibold uppercase text-purple-600">warranty</span>}
                                    <span className="block text-sm text-slate-700">{p.status === 'brought' ? `${p.qty} from the customer` : `${p.qty} @ ${money(p.unit_price)}`}{p.kit_name && ` · ${p.kit_name}`}</span>
                                    {p.status === 'wanted' && <span className="block text-sm text-amber-900">{p.from_branch ? `${p.from_branch} sends it` : p.on_order > 0 ? 'Ordered from the supplier' : 'On the list What to order'}</span>}
                                </td>
                                <td className="px-2 py-2"><StatusBadge status={p.status} label={!p.part_id && p.status === 'requested' ? 'to buy' : p.status === 'requested' && storeroom ? (p.kept >= p.qty ? 'kept aside for you' : 'asked for') : undefined} /></td>
                                <td className="space-x-2 space-y-1 px-3 py-2 text-right">
                                    {editable && p.part_id && ['requested', 'arrived'].includes(p.status) && (!storeroom || can('workshop.parts.hand-over')) && (
                                        <button onClick={() => router.post(route('workshop.jobs.parts.issue', [job.id, p.id]), {}, { preserveScroll: true })} className="rounded border border-slate-300 px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">Take from stock</button>
                                    )}
                                    {editable && p.part_id && p.status === 'requested' && p.kept < p.qty && can('workshop.jobs.parts.order') && shelves && <button onClick={() => act('workshop.jobs.parts.order', p)} className={small}>Order it</button>}
                                    {editable && ['requested', 'wanted'].includes(p.status) && p.kept < p.qty && can('workshop.parts.bought') && <button onClick={() => setBuy(p)} className={small}>I bought it</button>}
                                    {editable && ['requested', 'wanted', 'arrived'].includes(p.status) && (can('workshop.parts.cancel-any') || (p.mine && p.status === 'requested')) && <button onClick={() => act('workshop.jobs.parts.not-needed', p)} className={small}>Not needed</button>}
                                    {p.status === 'issued' && ['invoiced', 'closed'].includes(job.status) && can('workshop.warranty.store') && <Link href={route('workshop.warranty.index', { fitted: p.id })} className="rounded border border-slate-300 px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">It failed</Link>}
                                    {editable && p.status === 'issued' && (
                                        <button onClick={() => router.post(route('workshop.jobs.parts.return', [job.id, p.id]), {}, { preserveScroll: true })} className="rounded border border-slate-300 px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">Put back</button>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table></FindRows>
            )}
            {editable && (
                <div className="p-3 bg-slate-50/60 border-t border-slate-100 space-y-2">
                    {kitsHere && !picked && carKits.length > 0 && (
                        <div className="flex flex-wrap items-center gap-2"><span className="text-sm text-slate-700">Kits for this car:</span>{carKits.map((k) => <button key={k.id} type="button" onClick={() => setKit({ kit_id: k.id, name: k.name })} className="rounded-lg border border-sky-300 bg-sky-50 px-3 py-2 text-sm font-medium text-sky-900 hover:bg-sky-100">{k.name}</button>)}</div>
                    )}
                    {!picked ? (
                        <div className="relative">
                            <Search className="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-600" />
                            <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder={kitsHere ? 'Search a part or a kit to add…' : 'Search part to add…'} aria-label="Search part" className="w-full rounded-lg border border-slate-300 pl-9 pr-3 py-2 text-sm" />
                            {results.length + foundKits.length > 0 && (
                                <ul className="absolute z-30 mt-1 w-full rounded-lg bg-white shadow-lg border border-slate-100 overflow-hidden">
                                    {foundKits.map((k) => <li key={`kit-${k.id}`}><button type="button" onClick={() => { setKit({ kit_id: k.id, name: k.name }); setQuery(''); }} className="flex w-full gap-3 border-l-4 border-sky-600 px-3 py-2 text-left hover:bg-orange-50"><span className="min-w-0 flex-1 truncate font-semibold text-slate-900">{k.name}</span><span className="text-slate-600">kit of {k.parts} parts</span></button></li>)}
                                    {results.map((p) => (
                                        <li key={p.id}><button type="button" onClick={() => pick(p)} className="w-full flex gap-3 px-3 py-2 text-sm text-left hover:bg-orange-50"><span className="font-mono font-semibold text-slate-800">{p.part_number}</span><span className="flex-1 truncate text-slate-800">{p.description}{p.fits && <b className="ml-2 font-medium text-green-800">fits this car</b>}</span><span className="text-sm text-slate-700 tabular-nums">{p.free} free</span></button></li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    ) : (
                        <form onSubmit={submit} className="flex flex-wrap items-end gap-2">
                            <span className="font-mono text-sm font-semibold text-slate-800">{picked.part_number}</span>
                            <input type="number" step="0.01" min="0.01" value={data.qty} onChange={(e) => setData('qty', e.target.value)} aria-label="Qty" className="w-16 rounded border border-slate-300 px-2 py-1.5 text-sm text-right" />
                            <input type="number" step="0.01" min="0" value={data.unit_price} onChange={(e) => setData('unit_price', e.target.value)} placeholder="Price" aria-label="Unit price" className="w-24 rounded border border-slate-300 px-2 py-1.5 text-sm text-right" />
                            <label className="flex items-center gap-1 text-xs text-slate-500"><input type="checkbox" checked={data.is_warranty} onChange={(e) => setData('is_warranty', e.target.checked)} className="rounded border-slate-300 text-orange-600" /> Warranty</label>
                            {mayAsk && <AskFirst checked={data.ask} onChange={(v) => setData('ask', v)} />}
                            <button type="submit" disabled={processing || !data.unit_price} className="rounded-lg bg-orange-700 px-3 py-1.5 text-sm font-medium text-white hover:bg-orange-800 disabled:opacity-40">Add</button>
                            <button type="button" onClick={() => setPicked(null)} className="text-xs text-slate-600 hover:underline">Cancel</button>
                        </form>
                    )}
                </div>
            )}
            {editable && !picked && (
                <div className="flex flex-wrap gap-2 border-t border-slate-100 px-3 py-3">
                    {job.vehicle?.make_id && <button type="button" onClick={showFitting} className={small}>Parts that fit this car</button>}
                    {can('workshop.parts.bought') && !(job.status === 'estimate_sent' || (estimatesFirst && ['open', 'allocated'].includes(job.status))) && <button type="button" onClick={() => setBuy({})} className={small}>Bought for this job</button>}
                    {can('workshop.jobs.parts.brought') && <button type="button" onClick={() => setBring(true)} className={small}>The customer brings a part</button>}
                </div>
            )}
            {fitting && !picked && (
                <ul className="max-h-80 divide-y divide-slate-100 overflow-y-auto border-t border-slate-200">
                    {fitting.length === 0 && <li className="px-4 py-3 text-base text-slate-800">No part on our list is marked for this car yet. Search by name instead.</li>}
                    {fitting.map((p) => <li key={p.id}><button type="button" onClick={() => pick(p)} className="flex w-full gap-3 px-4 py-3 text-left text-base hover:bg-orange-50"><span className="flex-1 text-slate-900">{p.description}<span className="block font-mono text-sm text-slate-700">{p.part_number}</span></span><span className="tabular-nums text-slate-800">{p.free} free</span></button></li>)}
                </ul>
            )}
            <BuyForJob open={buy !== null} job={job} line={buy?.id ? buy : null} onClose={() => setBuy(null)} />
            <BringPart open={bring} job={job} onClose={() => setBring(false)} />
            <KitDialog kit={kit} customerId={job.customer?.id} branchId={job.branch_id} vatRate={vatRate} withLabour processing={adding} submitLabel="Add to the job" onClose={() => setKit(null)}
                onDone={({ kit_id, level, qty, picks }) => router.post(route('workshop.jobs.kits.store', job.id), { kit_id, level, qty, picks }, { preserveScroll: true, onStart: () => setAdding(true), onSuccess: () => setKit(null), onFinish: () => setAdding(false) })} />
        </div>
    );
}

/** The customer brings the part: written down, so nobody thinks later that it was ours. */
function BringPart({ open, job, onClose }) {
    const { data, setData, post, processing, errors, reset } = useForm({ description: '', qty: 1 });
    return (
        <RecordDialog open={open} onClose={onClose} title="The customer brings a part" description="It is written on the job. The customer does not pay for it, and it is not our stock." processing={processing} dirty={!!data.description} submitLabel="Write it down"
            onSubmit={() => post(route('workshop.jobs.parts.brought', job.id), { preserveScroll: true, onSuccess: () => { reset(); onClose(); } })}>
            <FormField label="Which part?" htmlFor="c-what" required error={errors.description}><input id="c-what" autoFocus value={data.description} onChange={(e) => setData('description', e.target.value)} className={input} /></FormField>
            <FormField label="How many?" htmlFor="c-qty" required error={errors.qty}><input id="c-qty" type="number" min="0.01" step="0.01" value={data.qty} onChange={(e) => setData('qty', e.target.value)} className={input} /></FormField>
        </RecordDialog>
    );
}

function WarrantySection({ claims }) {
    return (
        <div className="rounded-xl border border-slate-100 bg-white overflow-hidden">
            <div className="px-4 py-2.5 border-b border-slate-100 flex items-center gap-2"><ShieldCheck className="w-4 h-4 text-slate-600" /><h2 className="text-base font-semibold text-slate-900">Warranty claims</h2></div>
            <FindRows><table className="w-full text-sm">
                <tbody className="divide-y divide-slate-50">
                    {claims.map((c) => (
                        <tr key={c.id}>
                            <td className="px-4 py-2">
                                <EntityLink type="warranty_claim" id={c.id} label={c.claim_number} mono className="font-semibold" />
                                {c.supplier && <span className="block text-xs text-slate-600">against <EntityLink type="supplier" id={c.supplier_id} label={c.supplier} muted className="text-xs" /></span>}
                            </td>
                            <td className="px-2 py-2 text-right tabular-nums text-slate-700">{money(c.claim_amount)}</td>
                            <td className="px-4 py-2 text-right"><StatusBadge status={c.status === 'credited' ? 'complete' : c.status === 'rejected' ? 'rejected' : c.status === 'approved' ? 'approved' : 'submitted'} label={c.status} /></td>
                        </tr>
                    ))}
                </tbody>
            </table></FindRows>
        </div>
    );
}

/** Where this job sits in its workflow and everything it touches (UI-13). */
function JobConnections({ job }) {
    const issuedParts = job.parts.filter((p) => p.part_id && !['returned', 'not_needed'].includes(p.status));
    return (
        <RelatedLinks
            trace={[
                { type: 'job', current: true, label: job.job_number },
                job.invoice
                    ? { type: 'invoice', id: job.invoice.id, label: job.invoice.document_number }
                    : { type: 'invoice', pending: true, label: job.status === 'cancelled' ? 'No invoice' : 'Invoice' },
            ]}
            groups={[
                { title: 'Customer', items: job.customer ? [{ type: 'customer', id: job.customer.id, label: job.customer.name }] : [] },
                {
                    title: 'Car',
                    items: job.vehicle ? [
                        { type: 'vehicle', id: job.vehicle.id, label: job.vehicle.registration, mono: true },
                        ...(job.vehicle.model_id ? [{ type: 'model', id: job.vehicle.model_id, label: [job.vehicle.make, job.vehicle.model].filter(Boolean).join(' ') }] : []),
                    ] : [],
                },
                { title: 'Technician', items: job.technician ? [{ type: 'technician', id: job.technician.id, label: job.technician.name }] : [] },
                { title: 'Parts used', items: issuedParts.map((p) => ({ type: 'part', id: p.part_id, label: p.part_number, mono: true })) },
                { title: 'Warranty claims', items: job.warranty_claims.map((c) => ({ type: 'warranty_claim', id: c.id, label: c.claim_number, mono: true })) },
                { title: 'Invoice', items: job.invoice ? [{ type: 'invoice', id: job.invoice.id, label: job.invoice.document_number, mono: true }] : [] },
            ]}
        />
    );
}

function CostingPanel({ costing }) {
    const showCost = costing.total_cost !== null; // null: this role may not see cost
    const Row = ({ label, cost, billed }) => (
        <tr>
            <td className="py-1.5 text-slate-500">{label}</td>
            {showCost && <td className="py-1.5 text-right tabular-nums text-slate-500">{money(cost)}</td>}
            <td className="py-1.5 text-right tabular-nums text-slate-700">{money(billed)}</td>
        </tr>
    );
    return (
        <div className="rounded-xl border border-slate-100 bg-white p-5">
            <h2 className="text-base font-semibold text-slate-900 mb-3">{showCost ? 'What this job costs and earns' : 'What we charge for this job'}</h2>
            <FindRows><table className="w-full text-sm">
                <thead>
                    <tr className="text-xs text-slate-600 border-b border-slate-100">
                        <th className="py-1 text-left"></th>{showCost && <th className="py-1 text-right">Cost</th>}<th className="py-1 text-right">Charged</th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-50">
                    <Row label="Labour" cost={costing.labour_cost} billed={costing.labour_billed} />
                    {costing.small_items > 0 && <Row label="Small items" cost={0} billed={costing.small_items} />}
                    <Row label="Parts" cost={costing.parts_cost} billed={costing.parts_billed} />
                </tbody>
                <tfoot>
                    <tr className="border-t-2 border-slate-200 font-bold text-slate-900">
                        <td className="py-2">Total</td>
                        {showCost && <td className="py-2 text-right tabular-nums">{money(costing.total_cost)}</td>}
                        <td className="py-2 text-right tabular-nums">{money(costing.total_billed + costing.small_items)}</td>
                    </tr>
                </tfoot>
            </table></FindRows>
            {showCost && <div className={`mt-3 rounded-lg px-3 py-2 text-sm flex items-center justify-between ${costing.margin_pct >= 30 ? 'bg-emerald-50 text-emerald-700' : costing.margin_pct >= 0 ? 'bg-amber-50 text-amber-700' : 'bg-red-50 text-red-700'}`}>
                <span className="font-medium">Profit</span>
                <span className="font-bold tabular-nums">{costing.margin_pct}%</span>
            </div>}
        </div>
    );
}

function InvoicePanel({ job }) {
    const [paying, setPaying] = useState(false);
    const notTaken = job.parts.filter((p) => p.status === 'requested').length;
    const toPay = Math.max(0, Math.round((job.invoice_total - job.deposit_held) * 100) / 100);
    const tooMuch = job.deposit_held > job.invoice_total;

    return (
        <div className="space-y-3 rounded-xl border border-orange-200 bg-white p-5">
            <h2 className="font-semibold text-slate-800">Invoice this job</h2>
            <div className="flex items-baseline justify-between"><span className="text-sm text-slate-600">Total<VatOnly> with VAT</VatOnly></span><span className="text-xl font-bold tabular-nums text-slate-900"><MoneyDisplay amount={job.invoice_total} /></span></div>
            {job.deposit_held > 0 && <>
                <div className="flex items-baseline justify-between text-base text-slate-800"><span>Deposit paid</span><span className="tabular-nums">−<MoneyDisplay amount={job.deposit_held} /></span></div>
                <div className="flex items-baseline justify-between text-base font-semibold text-slate-900"><span>Still to pay</span><span className="tabular-nums"><MoneyDisplay amount={toPay} /></span></div>
            </>}
            {tooMuch && <p className="text-base text-red-800">The deposit is more than the invoice. Give it back first, then take the right amount.</p>}
            {notTaken > 0 && <p className="text-sm text-amber-800">{notTaken} part{notTaken === 1 ? ' was' : 's were'} not taken from stock and will not be charged.</p>}
            <button type="button" onClick={() => (toPay > 0 ? setPaying(true) : router.post(route('workshop.jobs.invoice', job.id), { payments: [] }))} disabled={job.invoice_total <= 0 || tooMuch || (job.needs_order_number && !job.order_number)} title={job.invoice_total <= 0 ? 'Add labour or parts first' : undefined}
                className="min-h-12 w-full rounded-lg bg-orange-700 px-4 py-3 text-base font-medium text-white hover:bg-orange-800 disabled:opacity-40">
                {toPay > 0 ? 'Make invoice and take payment' : 'Make invoice'}
            </button>
            {job.pays_else && <p className="text-base text-slate-800">The invoice goes to <b className="font-semibold">{job.payer.name}</b>.</p>}
            {job.needs_order_number && !job.order_number && <p className="text-base text-amber-900">{job.payer.name} wants an order number. Fill it in under Who pays.</p>}
            <PaymentDialog
                open={paying}
                onClose={() => setPaying(false)}
                title={`Payment for ${job.job_number}`}
                subtitle={job.payer?.name}
                total={toPay}
                customer={job.payer}
                initialMode={job.payer?.available_credit >= toPay && !job.payer.on_hold ? 'account' : 'cash'}
                submitTo={route('workshop.jobs.invoice', job.id)}
                submitLabel="Make invoice"
            />
        </div>
    );
}
