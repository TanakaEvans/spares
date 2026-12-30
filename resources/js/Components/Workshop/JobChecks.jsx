import { useEffect, useRef, useState } from 'react';
import { useForm } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import RecordDialog from '@/Components/RecordDialog';
import { Card, Field, Pills, input, quiet } from '@/Components/Workshop/kit';
import { useCan } from '@/lib/can';
import { place } from '@/lib/local';
import outline from '../../../data/car-outline.json';

const FUEL = [[0, 'Empty'], [1, 'A quarter'], [2, 'Half'], [3, 'Three quarters'], [4, 'Full']];
const KINDS = [['scratch', 'Scratch'], ['dent', 'Dent'], ['broken', 'Broken']];
const when = (at) => new Date(at).toLocaleString(place(), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
const kindOf = (k) => KINDS.find(([key]) => key === k)?.[1] ?? k;

/** The car from above. Press it to put a mark; press a mark to take it away. */
function CarMarks({ marks, onChange }) {
    const [kind, setKind] = useState('scratch');
    function put(e) {
        const box = e.currentTarget.getBoundingClientRect();
        const at = (v, from, size) => Math.round(Math.min(100, Math.max(0, ((v - from) / size) * 100)) * 10) / 10;
        onChange([...marks, { x: at(e.clientX, box.left, box.width), y: at(e.clientY, box.top, box.height), kind }]);
    }
    return (
        <div className="flex flex-wrap gap-5">
            <svg viewBox={`0 0 ${outline.width} ${outline.height}`} onClick={onChange && put} role="img" aria-label={`The car from above with ${marks.length} marks`} className={`w-44 shrink-0 ${onChange ? 'cursor-crosshair touch-manipulation' : ''}`}>
                <rect width={outline.width} height={outline.height} fill="transparent" />
                {outline.shapes.map((d) => <path key={d} d={d} className="fill-none stroke-slate-600" strokeWidth="2" />)}
                {marks.map((m, i) => (
                    <g key={`${m.x}-${m.y}-${i}`} onClick={(e) => { if (onChange) { e.stopPropagation(); onChange(marks.filter((_, k) => k !== i)); } }}>
                        <circle cx={(m.x / 100) * outline.width} cy={(m.y / 100) * outline.height} r="12" className="fill-red-700" />
                        <text x={(m.x / 100) * outline.width} y={(m.y / 100) * outline.height + 5} textAnchor="middle" fontSize="14" className="fill-white">{i + 1}</text>
                    </g>
                ))}
            </svg>
            <div className="min-w-0 flex-1 basis-44 space-y-3">
                {onChange && <><Pills label="Kind of mark" items={KINDS} value={kind} onPick={setKind} /><p className="text-base text-slate-700">Choose, then press on the car. Press a number to take it away.</p></>}
                {marks.length > 0 ? <ol className="list-decimal pl-6 text-base text-slate-900">{marks.map((m, i) => <li key={i}>{kindOf(m.kind)}</li>)}</ol> : <p className="text-base text-slate-900">No marks.</p>}
            </div>
        </div>
    );
}

/** Sign with a finger, a pen or the mouse. Gives a PNG picture, or '' when empty. */
function Signature({ onChange }) {
    const canvas = useRef(null);
    const last = useRef(null);
    const [signed, setSigned] = useState(false);
    useEffect(() => { const c = canvas.current; c.width = 600; c.height = 180; }, []);
    const spot = (e) => { const b = canvas.current.getBoundingClientRect(); return [((e.clientX - b.left) / b.width) * 600, ((e.clientY - b.top) / b.height) * 180]; };
    function draw(e) {
        if (!last.current) return;
        const g = canvas.current.getContext('2d'); const to = spot(e);
        g.lineWidth = 3; g.lineCap = 'round'; g.beginPath(); g.moveTo(...last.current); g.lineTo(...to); g.stroke();
        last.current = to;
    }
    function stop() { if (!last.current) return; last.current = null; setSigned(true); onChange(canvas.current.toDataURL('image/png')); }
    function clear() { canvas.current.getContext('2d').clearRect(0, 0, 600, 180); setSigned(false); onChange(''); }
    return (
        <div>
            <canvas ref={canvas} aria-label="Sign here" className="h-36 w-full touch-none rounded-lg border-2 border-slate-400 bg-white"
                onPointerDown={(e) => { e.currentTarget.setPointerCapture(e.pointerId); last.current = spot(e); draw(e); }} onPointerMove={draw} onPointerUp={stop} onPointerCancel={stop} />
            {signed && <button type="button" onClick={clear} className="min-h-11 text-base font-medium text-orange-800 underline underline-offset-2">Sign again</button>}
        </div>
    );
}

const answersOf = (items, given) => items.map((item) => ({ item, answer: given?.find((a) => a.item === item)?.answer ?? null }));

function Questions({ data, setData, choices }) {
    const set = (i, answer) => setData('answers', data.answers.map((a, k) => (k === i ? { ...a, answer } : a)));
    return (
        <ul className="divide-y divide-slate-200">
            {data.answers.map((a, i) => <li key={a.item} className="flex flex-wrap items-center justify-between gap-3 py-2 text-base text-slate-900"><span className="min-w-0 flex-1 basis-40">{a.item}</span><Pills label={a.item} items={choices} value={a.answer} onPick={(v) => set(i, v)} /></li>)}
        </ul>
    );
}

export function CheckIn({ job, checks, onClose }) {
    const was = checks.in;
    const form = useForm({ answers: answersOf(checks.in_items, was?.answers), fuel: was?.fuel ?? null, marks: was?.marks ?? [], remarks: was?.remarks ?? '', signature: '', signed_by: job.customer?.name ?? '' });
    const { data, setData, errors } = form;
    form.transform((d) => ({ ...d, answers: d.answers.filter((a) => a.answer) }));
    return (
        <RecordDialog open onClose={onClose} size="lg" title={`${job.vehicle.registration}: check the car in`} submitLabel="Save" processing={form.processing} dirty={form.isDirty}
            onSubmit={() => form.post(route('workshop.checks.in', job.id), { preserveScroll: true, onSuccess: onClose })}>
            {errors.check && <p role="alert" className="text-base text-red-700">{errors.check}</p>}
            <Questions data={data} setData={setData} choices={[['yes', 'Yes'], ['no', 'No']]} />
            <div><p className="mb-1 text-base font-medium text-slate-900">Fuel</p><Pills label="Fuel" items={FUEL} value={data.fuel} onPick={(v) => setData('fuel', v)} /></div>
            <div><p className="mb-2 text-base font-medium text-slate-900">Marks on the car</p><CarMarks marks={data.marks} onChange={(m) => setData('marks', m)} /></div>
            <Field label="Anything else you see (may stay empty)" error={errors.remarks}><textarea rows={2} maxLength={1000} value={data.remarks} onChange={(e) => setData('remarks', e.target.value)} className={`${input} py-2`} /></Field>
            <div><p className="mb-1 text-base font-medium text-slate-900">The customer signs here</p><Signature onChange={(v) => setData('signature', v)} />
                {errors.signature && <p role="alert" className="text-base text-red-700">{errors.signature}</p>}
                <p className="text-base text-slate-700">After signing it cannot be changed. No signature on the screen? Save, then print the sheet and let them sign it.</p></div>
            {data.signature && <Field label="Who signs?" error={errors.signed_by}><input maxLength={100} value={data.signed_by} onChange={(e) => setData('signed_by', e.target.value)} className={input} /></Field>}
        </RecordDialog>
    );
}

export function FinalCheck({ job, checks, onClose }) {
    const form = useForm({ answers: answersOf(checks.final_items) });
    return (
        <RecordDialog open onClose={onClose} title={`${job.vehicle?.registration ?? job.job_number}: final check`} submitLabel="All checked, job finished" processing={form.processing} dirty={form.isDirty} submitDisabled={form.data.answers.some((a) => !a.answer)}
            onSubmit={() => form.post(route('workshop.checks.final', job.id), { preserveScroll: true, onSuccess: onClose, onError: (e) => { if (!e.check) onClose(); } })}>
            {form.errors.check && <p role="alert" className="text-base text-red-700">{form.errors.check}</p>}
            <Questions data={form.data} setData={form.setData} choices={[['ok', 'In order'], ['not_here', 'Not on this car']]} />
            <p className="text-base text-slate-700">Something is wrong? Press Cancel, and carry on with the job.</p>
        </RecordDialog>
    );
}

export function Collected({ job, onClose }) {
    const form = useForm({ collected_by: job.customer?.name ?? '', returned: '' });
    return (
        <RecordDialog open onClose={onClose} title="The car leaves" submitLabel="Car collected" processing={form.processing} submitDisabled={!form.data.collected_by.trim()}
            onSubmit={() => form.post(route('workshop.handover.store', job.id), { preserveScroll: true, onSuccess: onClose })}>
            <Field label="Who takes the car?" error={form.errors.collected_by ?? form.errors.check}><input autoFocus maxLength={100} value={form.data.collected_by} onChange={(e) => form.setData('collected_by', e.target.value)} className={input} /></Field>
            <Field label="Given back with it: keys, old parts (may stay empty)" error={form.errors.returned}><input maxLength={500} value={form.data.returned} onChange={(e) => form.setData('returned', e.target.value)} className={input} /></Field>
        </RecordDialog>
    );
}

/** What was written down when the car came and when it left. */
export default function JobChecks({ checks }) {
    if (!checks?.in && !checks?.out_at && !checks?.collected) return null;
    const c = checks.in;
    return (
        <Card title="The car when it came">
            {c && (
                <div className="grid gap-5 sm:grid-cols-2">
                    <div className="text-base text-slate-900">
                        <ul className="divide-y divide-slate-200">{c.answers.map((a) => <li key={a.item} className="flex justify-between gap-3 py-1.5"><span>{a.item}</span><b className="font-semibold">{a.answer === 'yes' ? 'Yes' : 'No'}</b></li>)}
                            {c.fuel !== null && <li className="flex justify-between gap-3 py-1.5"><span>Fuel</span><b className="font-semibold">{FUEL[c.fuel][1]}</b></li>}</ul>
                        {c.remarks && <p className="mt-2 whitespace-pre-line">{c.remarks}</p>}
                        <p className="mt-2 text-sm text-slate-700">{when(c.at)} · {c.signed_by ? `signed by ${c.signed_by}` : 'not signed on the screen'}</p>
                    </div>
                    <CarMarks marks={c.marks} />
                </div>
            )}
            {checks.out_at && <p className="mt-3 text-base text-slate-900">Final check done: {when(checks.out_at)}.</p>}
            {checks.collected && <p className="mt-1 text-base text-slate-900">Collected by {checks.collected.by}: {when(checks.collected.at)}.{checks.collected.returned && ` Given back: ${checks.collected.returned}.`}</p>}
        </Card>
    );
}

/** The papers of a job. */
export function Papers({ job, checks }) {
    const { can } = useCan();
    if (!can('workshop.jobs.print')) return null;
    const list = [['card', 'Job card'], checks?.in && ['checkin', 'Check-in sheet'], ['invoiced', 'closed'].includes(job.status) && ['release', 'Release note']].filter(Boolean);
    return (
        <Card title="Print">
            <div className="flex flex-wrap gap-2">{list.map(([what, label]) => <a key={what} href={route('workshop.jobs.print', [job.id, what])} target="_blank" rel="noreferrer" className={quiet}><Printer className="h-5 w-5" />{label}</a>)}</div>
        </Card>
    );
}
