import { useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import EntityLink from '@/Components/EntityLink';
import RecordDialog from '@/Components/RecordDialog';
import Select from '@/Components/Select';
import { Card, Field, input, primary, quiet } from '@/Components/Workshop/kit';
import { useCan } from '@/lib/can';
import { day, place } from '@/lib/local';

const TONE = { good: 'text-green-800', soon: 'text-amber-800', bad: 'text-red-700', not_here: 'text-slate-600' };

/** Inspections of this car: start one from a template, answer it, finish it. */
export function InspectionTab({ job, inspections, choices, technicians, editable }) {
    const { can } = useCan();
    const { errors } = usePage().props;
    const [template, setTemplate] = useState('');
    const [who, setWho] = useState(job.technician?.id ?? '');
    const may = editable && job.status !== 'completed' && can('workshop.inspections.store');
    const start = () => router.post(route('workshop.inspections.store', job.id), { template_id: template, technician_id: who || null }, { preserveScroll: true, onSuccess: () => setTemplate('') });
    return (
        <div className="space-y-5">
            {errors.inspection && <p role="alert" className="text-base text-red-700">{errors.inspection}</p>}
            {may && (
                <Card title="Start an inspection">
                    {choices.templates.length === 0 ? <p className="text-base text-slate-800">There is no inspection template yet. Make one under Workshop Configuration, Inspection Templates.</p> : (
                        <div className="flex flex-wrap items-end gap-3">
                            <Field label="What to look at" error={errors.template_id}><Select value={template} onChange={(e) => setTemplate(e.target.value)} className={`${input} min-w-64`}><option value="">Choose a template</option>{choices.templates.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}</Select></Field>
                            <Field label="Who looks"><Select value={who} onChange={(e) => setWho(e.target.value)} className={`${input} min-w-48`}><option value="">Not chosen</option>{technicians.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}</Select></Field>
                            <button type="button" disabled={!template} onClick={start} className={primary}>Start</button>
                        </div>
                    )}
                </Card>
            )}
            {inspections.length === 0 && <p className="rounded-xl border border-slate-200 bg-white p-5 text-base text-slate-800">This car was not inspected on this job yet.</p>}
            {inspections.map((i) => (i.finished || !may ? <Answers key={i.id} inspection={i} choices={choices} /> : <Sheet key={i.id} inspection={i} choices={choices} />))}
        </div>
    );
}

function Answers({ inspection: i, choices }) {
    return (
        <Card title={i.name}>
            <p className="mb-3 text-base text-slate-700">{i.finished ? `Finished ${day(i.finished)}` : `Started ${day(i.started)}, not finished`}{i.technician && <> by <EntityLink type="technician" id={i.technician_id} label={i.technician} /></>}</p>
            <ul className="divide-y divide-slate-200">{i.answers.map((a, n) => <li key={n} className="flex flex-wrap gap-x-4 py-2 text-base"><span className="flex-1 text-slate-900">{a.item}{a.note && <span className="block text-sm text-slate-700">{a.note}</span>}</span><span className={`font-medium ${TONE[a.answer] ?? 'text-slate-600'}`}>{choices.answers[a.answer] ?? 'No answer'}</span></li>)}</ul>
            {i.summary && <p className="mt-3 text-base text-slate-900"><strong className="font-semibold">In short: </strong>{i.summary}</p>}
        </Card>
    );
}

/** The open sheet: one press for each point. */
function Sheet({ inspection: i, choices }) {
    const form = useForm({ answers: i.answers.map((a) => ({ answer: a.answer, note: a.note ?? '' })), summary: i.summary ?? '' });
    const { data, setData } = form;
    const set = (n, more) => setData('answers', data.answers.map((a, x) => (x === n ? { ...a, ...more } : a)));
    const save = (finish) => { form.transform((d) => ({ ...d, finish })); form.put(route('workshop.inspections.update', i.id), { preserveScroll: true }); };
    const left = data.answers.filter((a) => !a.answer).length;
    return (
        <Card title={i.name}>
            <ul className="divide-y divide-slate-200">
                {i.answers.map((a, n) => (
                    <li key={n} className="flex flex-wrap items-center gap-3 py-3">
                        <span className="min-w-48 flex-1 text-base font-medium text-slate-900">{a.item}</span>
                        <span role="group" aria-label={a.item} className="flex flex-wrap gap-1.5">
                            {Object.entries(choices.answers).map(([key, label]) => (
                                <button key={key} type="button" aria-pressed={data.answers[n].answer === key} onClick={() => set(n, { answer: key })}
                                    className="min-h-11 rounded-lg border border-slate-300 bg-white px-3 text-sm font-medium text-slate-800 hover:bg-slate-50 aria-pressed:border-orange-700 aria-pressed:bg-orange-700 aria-pressed:text-white">{label}</button>
                            ))}
                        </span>
                        {['soon', 'bad'].includes(data.answers[n].answer) && <input value={data.answers[n].note} maxLength={200} onChange={(e) => set(n, { note: e.target.value })} placeholder="What is wrong?" aria-label={`What is wrong: ${a.item}`} className={input} />}
                    </li>
                ))}
            </ul>
            <div className="mt-4 space-y-3">
                <Field label="In short (may stay empty)" error={form.errors.summary}><textarea rows={2} maxLength={1000} value={data.summary} onChange={(e) => setData('summary', e.target.value)} className={`${input} py-2`} /></Field>
                <div className="flex flex-wrap items-center gap-3">
                    <button type="button" disabled={form.processing || left > 0} onClick={() => save(true)} className={primary}>Finish the inspection</button>
                    <button type="button" disabled={form.processing} onClick={() => save(false)} className={quiet}>Save and go on later</button>
                    {left > 0 && <span className="text-base text-slate-700">{left} still to answer</span>}
                </div>
            </div>
        </Card>
    );
}

const STATE = { proposed: 'On the quotation', later: 'Noted for a later visit', dismissed: 'Nothing to do' };

/** What is wrong with the car, and what is done about each thing. */
export function Findings({ job, findings, choices, labourCodes, editable }) {
    const { can } = useCan();
    const { errors } = usePage().props;
    const form = useForm({ description: '', urgency: 'soon' });
    const [work, setWork] = useState(null);
    const open = editable && job.status !== 'completed';
    const decide = (f, what) => router.post(route('workshop.findings.decide', f.id), { do: what }, { preserveScroll: true });
    return (
        <Card title="What is wrong">
            {errors.finding && <p role="alert" className="mb-3 text-base text-red-700">{errors.finding}</p>}
            {findings.length === 0 && <p className="text-base text-slate-700">Nothing is written down yet. A finished inspection puts its findings here, or add one below.</p>}
            <ul className="divide-y divide-slate-200">
                {findings.map((f) => (
                    <li key={f.id} className="flex flex-wrap items-center gap-3 py-3 text-base">
                        <span className="min-w-56 flex-1 text-slate-900">{f.description}<span className={`block text-sm ${f.urgency === 'safety' ? 'font-medium text-red-700' : 'text-slate-700'}`}>{f.says}{f.from && `, from ${f.from}`}</span></span>
                        {f.state !== 'open' ? <span className="text-slate-700">{STATE[f.state]}</span> : open && can('workshop.findings.decide') && (
                            <span className="flex flex-wrap gap-2">
                                <button type="button" onClick={() => setWork(f)} className={quiet}>Put on the quotation</button>
                                {job.vehicle && <button type="button" onClick={() => decide(f, 'later')} className={quiet}>Later</button>}
                                <button type="button" onClick={() => decide(f, 'dismiss')} className={quiet}>Nothing to do</button>
                            </span>
                        )}
                    </li>
                ))}
            </ul>
            {open && can('workshop.findings.store') && (
                <form onSubmit={(e) => { e.preventDefault(); form.post(route('workshop.findings.store', job.id), { preserveScroll: true, onSuccess: () => form.reset() }); }} className="mt-4 flex flex-wrap items-end gap-3 border-t border-slate-200 pt-4">
                    <div className="min-w-64 flex-1"><Field label="Add something you found" error={form.errors.description}><input maxLength={255} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} className={input} /></Field></div>
                    <Field label="How urgent"><Select value={form.data.urgency} onChange={(e) => form.setData('urgency', e.target.value)} className={`${input} min-w-48`}>{Object.entries(choices.urgencies).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</Select></Field>
                    <button type="submit" disabled={form.processing || !form.data.description.trim()} className={quiet}>Add</button>
                </form>
            )}
            {work && <ProposeWork finding={work} labourCodes={labourCodes} onClose={() => setWork(null)} />}
        </Card>
    );
}

function ProposeWork({ finding, labourCodes, onClose }) {
    const form = useForm({ do: 'propose', labour_code_id: '', hours: '', rate: '' });
    const { data, setData, errors } = form;
    const code = (id) => { const c = labourCodes.find((x) => String(x.id) === String(id)); setData((d) => ({ ...d, labour_code_id: id, hours: c?.standard_hours ?? d.hours, rate: c?.default_rate ?? d.rate })); };
    return (
        <RecordDialog open onClose={onClose} title="Put the work on the quotation" description={finding.description} submitLabel="Add the work" processing={form.processing} dirty={form.isDirty} submitDisabled={data.hours === ''}
            onSubmit={() => form.post(route('workshop.findings.decide', finding.id), { preserveScroll: true, onSuccess: onClose })}>
            <Field label="Type of work" error={errors.labour_code_id}><Select value={data.labour_code_id} onChange={(e) => code(e.target.value)} className={input}><option value="">Other work</option>{labourCodes.map((c) => <option key={c.id} value={c.id}>{c.description}</option>)}</Select></Field>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Hours" error={errors.hours}><input type="number" min="0" step="0.1" value={data.hours} onChange={(e) => setData('hours', e.target.value)} className={input} /></Field>
                <Field label="Price for one hour" error={errors.rate}><input type="number" min="0" step="0.01" value={data.rate} onChange={(e) => setData('rate', e.target.value)} className={input} /></Field>
            </div>
            <p className="text-base text-slate-700">Parts for it are added under Parts &amp; Materials.</p>
        </RecordDialog>
    );
}

/** Everything that happened to this job, the newest first. */
export function JobHistory({ history }) {
    return (
        <Card title="Activity History">
            {history.length === 0 ? <p className="text-base text-slate-700">Nothing is written down yet. From now on every step is.</p> : (
                <ol className="divide-y divide-slate-200">{history.map((h) => (
                    <li key={h.id} className="flex flex-wrap gap-x-4 py-2 text-base"><time className="w-44 shrink-0 text-slate-700">{new Date(h.at).toLocaleString(place(), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })}</time><span className="min-w-48 flex-1 text-slate-900">{h.text}</span><span className="text-slate-700">{h.by ?? 'By itself'}</span></li>
                ))}</ol>
            )}
        </Card>
    );
}

/** One choice puts the labour, package and inspection of a service on the job. */
export function AddService({ job, services, editable }) {
    const { can } = useCan();
    const { errors } = usePage().props;
    const [pick, setPick] = useState('');
    if (!editable || job.status === 'completed' || !can('workshop.jobs.services.store') || services.length === 0) return null;
    const groups = [...new Set(services.map((s) => s.category ?? 'Other'))];
    return (
        <Card title="Add a service">
            <div className="flex flex-wrap items-center gap-3">
                <Select value={pick} onChange={(e) => setPick(e.target.value)} aria-label="Service" className={`${input} max-w-md`}><option value="">Choose from the catalogue</option>{groups.map((g) => <optgroup key={g} label={g}>{services.filter((s) => (s.category ?? 'Other') === g).map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</optgroup>)}</Select>
                <button type="button" disabled={!pick} onClick={() => router.post(route('workshop.jobs.services.store', job.id), { service_id: pick }, { preserveScroll: true, onSuccess: () => setPick('') })} className={quiet}>Put on the job</button>
            </div>
            {(errors.service || errors.service_id) && <p role="alert" className="mt-2 text-base text-red-700">{errors.service ?? errors.service_id}</p>}
        </Card>
    );
}

/** The people and the place of this job. */
export function TeamTab({ job, technicians, bays, editable }) {
    const { can } = useCan();
    const { errors } = usePage().props;
    const may = editable && job.status !== 'completed' && can('workshop.assignments.job');
    const mayJob = may || (editable && job.status !== 'completed' && can('workshop.jobs.update'));
    const save = (name, id, data) => router.patch(route(name, id), data, { preserveScroll: true });
    const own = job.labours.filter((l) => !l.outside_by);
    const people = <>{technicians.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}</>;
    // Whoever may change the job but not give out work can still choose its technician, as before.
    const first = (v) => (may ? save('workshop.assignments.job', job.id, { technician_id: v || null }) : v && save('workshop.jobs.update', job.id, { technician_id: v }));
    return (
        <Card title="Technicians">
            {(errors.technician_id || errors.bay_id) && <p role="alert" className="mb-3 text-base text-red-700">{errors.technician_id ?? errors.bay_id}</p>}
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Technician of this job"><Select disabled={!mayJob} value={job.technician?.id ?? ''} onChange={(e) => first(e.target.value)} className={input}><option value="">Not chosen yet</option>{people}</Select></Field>
                <Field label="Bay" hint={bays.length === 0 ? 'Add bays under Workshop Configuration.' : null}><Select disabled={!may || bays.length === 0} value={job.bay_id ?? ''} onChange={(e) => save('workshop.assignments.job', job.id, { bay_id: e.target.value || null })} className={input}><option value="">No bay</option>{bays.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</Select></Field>
            </div>
            {own.length > 0 && <h3 className="mt-5 text-base font-semibold text-slate-900">Who does which task</h3>}
            <ul className="divide-y divide-slate-200">{own.map((l) => (
                <li key={l.id} className="flex flex-wrap items-center gap-3 py-2 text-base"><span className="min-w-48 flex-1 text-slate-900">{l.description} <span className="text-slate-700">{l.hours} h</span></span>
                    <div className="w-64"><Select disabled={!may} value={l.technician_id ?? ''} aria-label={`Technician for ${l.description}`} onChange={(e) => save('workshop.assignments.task', l.id, { technician_id: e.target.value || null })} className={input}><option value="">Not chosen yet</option>{people}</Select></div></li>
            ))}</ul>
        </Card>
    );
}
