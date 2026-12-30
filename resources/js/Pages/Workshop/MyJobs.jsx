import { useEffect, useRef, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Camera, Check, Clock, Delete, LogOut, PackagePlus, Pause, Play } from 'lucide-react';
import FlashToasts from '@/Components/FlashToasts';
import RecordDialog from '@/Components/RecordDialog';
import StatusBadge from '@/Components/StatusBadge';
import { Field, input } from '@/Components/Workshop/kit';
import { useCan } from '@/lib/can';
import { place } from '@/lib/local';

// Large enough for a thumb in a glove.
const big = 'inline-flex min-h-16 items-center justify-center gap-3 rounded-xl px-5 text-xl font-semibold disabled:opacity-40';
const main = `${big} bg-orange-700 text-white hover:bg-orange-800`;
const other = `${big} border-2 border-slate-400 bg-white text-slate-900 hover:bg-slate-50`;
const WHY = { parts: 'I wait for a part', customer: 'I wait for the customer', break: 'Break', other_job: 'Other work' };
const LIGHT = { late: ['border-l-red-600', 'text-red-800', ', late'], soon: ['border-l-amber-500', 'text-amber-900', ', soon'], ok: ['border-l-green-600', 'text-slate-800', ''] };
const go = (name, id, data = {}, more = {}) => router.post(route(`workshop.my-jobs.${name}`, id), data, { preserveScroll: true, ...more });

export default function MyJobs({ who, mechanics, own, forgetAfter, day, running, jobs }) {
    const { errors } = usePage().props;
    const { can } = useCan();
    return (
        <main className="min-h-screen bg-slate-100 pb-10">
            <Head title="My jobs" />
            <FlashToasts />
            <header className="flex flex-wrap items-center gap-3 bg-slate-900 px-4 py-3 text-white">
                <h1 className="flex-1 text-2xl font-semibold">{who ? who.name : 'Who are you?'}</h1>
                {can('workshop.board') && <Link href={route('workshop.board')} className="rounded-lg px-3 py-3 text-lg font-medium hover:bg-slate-700">Workshop</Link>}
                {who && !own && <button type="button" onClick={() => go('leave')} className="rounded-lg bg-white px-5 py-3 text-lg font-semibold text-slate-900">Somebody else</button>}
                {!who && !can('workshop.board') && <button type="button" onClick={() => router.post(route('logout'))} className="flex items-center gap-2 rounded-lg px-3 py-3 text-lg font-medium hover:bg-slate-700"><LogOut className="h-5 w-5" />Log out</button>}
            </header>
            <div className="mx-auto max-w-5xl space-y-4 p-4">
                {(errors.clock || (who && errors.text) || errors.photo) && <p role="alert" className="rounded-xl border-2 border-red-300 bg-red-50 px-5 py-4 text-xl text-red-900">{errors.clock ?? errors.text ?? errors.photo}</p>}
                {who ? <Mine {...{ who, own, forgetAfter, day, running, jobs }} /> : <Names mechanics={mechanics} error={errors.pin} />}
            </div>
        </main>
    );
}

function Names({ mechanics, error }) {
    const [name, setName] = useState(null);
    const [pin, setPin] = useState('');
    const [busy, setBusy] = useState(false);
    const press = (n) => {
        if (busy || pin.length > 3) return;
        const next = pin + n;
        setPin(next);
        if (next.length === 4) {
            setBusy(true);
            router.post(route('workshop.my-jobs.enter'), { technician_id: name.id, pin: next }, { onFinish: () => { setBusy(false); setPin(''); } });
        }
    };
    // A tablet with a keyboard may type too.
    const typed = useRef(press);
    typed.current = press;
    useEffect(() => {
        if (!name) return undefined;
        const f = (e) => { if (/^\d$/.test(e.key)) typed.current(e.key); if (e.key === 'Backspace') setPin((p) => p.slice(0, -1)); };
        window.addEventListener('keydown', f);
        return () => window.removeEventListener('keydown', f);
    }, [name]);

    if (!name) {
        return (
            <>
                {error && <p role="alert" className="text-xl text-red-800">{error}</p>}
                {mechanics.length === 0 && <p className="rounded-xl bg-white p-6 text-xl text-slate-900">No mechanic has a PIN yet. The office gives one under Workshop, More, Mechanics.</p>}
                <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">{mechanics.map((m) => <li key={m.id}><button type="button" onClick={() => setName(m)} className={`${other} min-h-24 w-full`}>{m.name}</button></li>)}</ul>
            </>
        );
    }
    return (
        <section aria-label="PIN" className="mx-auto max-w-sm rounded-2xl bg-white p-6 text-center">
            <h2 className="text-2xl font-semibold text-slate-900">{name.name}</h2>
            <p className="mt-1 text-lg text-slate-800">Your PIN</p>
            <p aria-label={`${pin.length} of 4 numbers`} className="my-4 flex justify-center gap-4">{[0, 1, 2, 3].map((i) => <span key={i} className={`h-5 w-5 rounded-full border-2 border-slate-600 ${i < pin.length ? 'bg-slate-900' : ''}`} />)}</p>
            {error && <p role="alert" className="mb-3 text-lg text-red-800">{error}</p>}
            <div className="grid grid-cols-3 gap-3">
                {[1, 2, 3, 4, 5, 6, 7, 8, 9].map((n) => <button key={n} type="button" disabled={busy} onClick={() => press(String(n))} className={`${other} text-2xl`}>{n}</button>)}
                <button type="button" onClick={() => { setName(null); setPin(''); }} className={`${big} text-lg text-slate-800`}>Back</button>
                <button type="button" disabled={busy} onClick={() => press('0')} className={`${other} text-2xl`}>0</button>
                <button type="button" aria-label="Take the last number away" onClick={() => setPin(pin.slice(0, -1))} className={`${big} text-slate-800`}><Delete className="h-7 w-7" /></button>
            </div>
        </section>
    );
}

function Mine({ who, own, forgetAfter, day, running, jobs }) {
    const [dialog, setDialog] = useState(null); // {what, job}
    // A shared tablet nobody touches goes back to the names.
    useEffect(() => {
        if (own) return undefined;
        let t;
        const again = () => { clearTimeout(t); t = setTimeout(() => go('leave'), forgetAfter * 60000 - 15000); };
        again();
        const on = ['pointerdown', 'keydown'];
        on.forEach((e) => window.addEventListener(e, again));
        return () => { clearTimeout(t); on.forEach((e) => window.removeEventListener(e, again)); };
    }, [own, forgetAfter]);

    const now = jobs.find((j) => j.id === running?.job_id);
    const mine = jobs.filter((j) => j.id !== now?.id && j.mine);
    const free = jobs.filter((j) => j.id !== now?.id && !j.mine);
    const card = (j) => <Job key={j.id} j={j} since={j.id === now?.id ? running.since : null} onDo={(what) => setDialog({ what, job: j })} />;
    return (
        <>
            {!day && <button type="button" onClick={() => go('day', undefined, { at: 'start' })} className={`${main} w-full`}><Play className="h-6 w-6" />Start my day</button>}
            {now && card(now)}
            <h2 className="pt-2 text-xl font-semibold text-slate-900">{now ? 'My other jobs' : 'My jobs'}</h2>
            {mine.length === 0 && <p className="rounded-xl bg-white p-5 text-lg text-slate-800">{now ? 'No other jobs.' : 'No jobs for you now. Ask the office, or take one below.'}</p>}
            {mine.map(card)}
            {free.length > 0 && <><h2 className="pt-2 text-xl font-semibold text-slate-900">No mechanic chosen yet</h2>{free.map(card)}</>}
            {day && <button type="button" onClick={() => setDialog({ what: 'home' })} className={`${other} mt-4 w-full`}>I go home</button>}

            {dialog?.what === 'pause' && <Choices title="Why do you stop?" onClose={() => setDialog(null)}>{Object.entries(WHY).map(([k, label]) => <button key={k} type="button" onClick={() => go('pause', dialog.job.id, { reason: k }, { onFinish: () => setDialog(null) })} className={`${other} w-full`}>{label}</button>)}</Choices>}
            {dialog?.what === 'home' && <Choices title="Go home?" onClose={() => setDialog(null)}><button type="button" onClick={() => go('day', undefined, { at: 'end' }, { onFinish: () => setDialog(null) })} className={`${main} w-full`}>Yes, my day is over</button></Choices>}
            {dialog?.what === 'finish' && <Finish job={dialog.job} onClose={() => setDialog(null)} />}
            {dialog?.what === 'found' && <Found job={dialog.job} onClose={() => setDialog(null)} />}
            {dialog?.what === 'part' && <NeedPart job={dialog.job} onClose={() => setDialog(null)} />}
        </>
    );
}

function Running({ since }) {
    const [now, setNow] = useState(Date.now());
    useEffect(() => { const t = setInterval(() => setNow(Date.now()), 10000); return () => clearInterval(t); }, []);
    const m = Math.max(0, Math.floor((now - new Date(since)) / 60000));
    return <span className="flex items-center gap-2 rounded-lg bg-green-700 px-4 py-2 text-xl font-semibold tabular-nums text-white"><Clock className="h-6 w-6" />{Math.floor(m / 60)}:{String(m % 60).padStart(2, '0')}</span>;
}

function Job({ j, since, onDo }) {
    const [busy, setBusy] = useState(false);
    const [edge, words, say] = LIGHT[j.light] ?? ['border-l-slate-400', 'text-slate-800', ''];
    return (
        <article aria-label={j.plate ?? j.job_number} className={`rounded-2xl border-2 border-l-8 bg-white p-5 ${edge} ${since ? 'border-y-green-700 border-r-green-700' : 'border-y-slate-300 border-r-slate-300'}`}>
            <div className="flex flex-wrap items-start gap-3">
                <div className="min-w-0 flex-1">
                    <h3 className="font-mono text-3xl font-semibold text-slate-900">{j.plate ?? j.job_number}</h3>
                    <p className="text-lg text-slate-800">{[j.car, j.customer].filter(Boolean).join(' · ')}</p>
                    {j.promised_at && <p className={`text-lg font-medium ${words}`}>Ready by {new Date(j.promised_at).toLocaleString(place(), { weekday: 'short', hour: '2-digit', minute: '2-digit' })}{say}</p>}
                </div>
                {since ? <Running since={since} /> : <StatusBadge status={j.status} label={j.status === 'open' ? 'new' : j.status === 'approved' ? 'ready to start' : undefined} className="text-base" />}
            </div>
            {j.fault && <p className="mt-3 whitespace-pre-line text-xl text-slate-900">{j.fault}</p>}
            {j.work.length > 0 && <ul className="mt-3 list-disc space-y-1 pl-6 text-lg text-slate-900">{j.work.map((w, i) => <li key={i}>{w.text}{w.hours > 0 && <span className="text-slate-700"> · {w.hours} hours</span>}</li>)}</ul>}
            {j.parts.length > 0 && <ul className="mt-3 space-y-2 text-lg text-slate-900">{j.parts.map((p) => <li key={p.id} className="flex flex-wrap items-center gap-2"><span>{p.qty} × {p.text}</span><StatusBadge status={p.status} label={{ issued: 'you have it', requested: 'asked for' }[p.status]} /></li>)}</ul>}
            {j.notes.length > 0 && <ul className="mt-3 space-y-2 border-t border-slate-200 pt-3 text-base text-slate-800">{j.notes.map((n) => <li key={n.id}>{n.by}: {n.text ?? 'photo'}{n.finding && (n.open ? ' (the office has it)' : ' (done)')}</li>)}</ul>}
            <div className="mt-4 grid gap-3 sm:grid-cols-2">
                {since ? <>
                    <button type="button" onClick={() => onDo('pause')} className={other}><Pause className="h-6 w-6" />Stop for now</button>
                    <button type="button" onClick={() => onDo('finish')} className={main}><Check className="h-6 w-6" />Finished</button>
                </> : <button type="button" disabled={!j.may_start || busy} onClick={() => { setBusy(true); go('start', j.id, {}, { onFinish: () => setBusy(false) }); }} className={`${main} sm:col-span-2`}><Play className="h-6 w-6" />{!j.may_start ? 'Wait: the customer has not said yes' : j.status === 'in_progress' ? 'Go on' : 'Start'}</button>}
                <button type="button" onClick={() => onDo('part')} className={other}><PackagePlus className="h-6 w-6" />I need a part</button>
                <button type="button" onClick={() => onDo('found')} className={other}><Camera className="h-6 w-6" />I found something</button>
            </div>
        </article>
    );
}

const Choices = ({ title, onClose, children }) => <RecordDialog open onClose={onClose} title={title} submitLabel={null} onSubmit={() => {}}><div className="space-y-3">{children}</div></RecordDialog>;

function Finish({ job, onClose }) {
    const form = useForm({ work_done: '' });
    return (
        <RecordDialog open onClose={onClose} title={`${job.plate ?? job.job_number}: finished?`} submitLabel="Yes, finished" processing={form.processing} onSubmit={() => form.post(route('workshop.my-jobs.finish', job.id), { preserveScroll: true, onFinish: onClose })}>
            <Field label="What did you do? (may stay empty)"><textarea rows={4} maxLength={2000} value={form.data.work_done} onChange={(e) => form.setData('work_done', e.target.value)} className={`${input} py-2 text-lg`} /></Field>
        </RecordDialog>
    );
}

function Found({ job, onClose }) {
    const form = useForm({ text: '', photo: null });
    return (
        <RecordDialog open onClose={onClose} title="What did you find?" description="The office sees it at once and asks the customer." submitLabel="Send to the office" processing={form.processing} submitDisabled={!form.data.photo && !form.data.text.trim()}
            onSubmit={() => form.post(route('workshop.my-jobs.found', job.id), { preserveScroll: true, forceFormData: true, onSuccess: onClose })}>
            <Field label="Take a photo" error={form.errors.photo}><input type="file" accept="image/*" capture="environment" onChange={(e) => form.setData('photo', e.target.files[0] ?? null)} className="block w-full py-2 text-lg" /></Field>
            <Field label="Say what is wrong" error={form.errors.text}><textarea rows={3} maxLength={1000} value={form.data.text} onChange={(e) => form.setData('text', e.target.value)} className={`${input} py-2 text-lg`} /></Field>
        </RecordDialog>
    );
}

function NeedPart({ job, onClose }) {
    const [q, setQ] = useState('');
    const [found, setFound] = useState([]);
    const form = useForm({ part_id: null, text: '', qty: 1 });
    const { data, setData, errors } = form;
    useEffect(() => {
        const t = setTimeout(async () => { try { setFound((await window.axios.get(route('workshop.my-jobs.parts', { job: job.id, q }))).data.parts ?? []); } catch { /* keep the last list */ } }, q ? 250 : 0);
        return () => clearTimeout(t);
    }, [q, job.id]);
    const picked = found.find((p) => p.id === data.part_id);
    return (
        <RecordDialog open onClose={onClose} title={`A part for ${job.plate ?? job.job_number}`} submitLabel="Ask for it" processing={form.processing} submitDisabled={!data.part_id && !q.trim()}
            onSubmit={() => { form.transform((d) => ({ ...d, text: d.part_id ? null : q })); form.post(route('workshop.my-jobs.need-part', job.id), { preserveScroll: true, onFinish: onClose }); }}>
            <Field label="Which part?" error={errors.text ?? errors.part_id}><input autoFocus value={q} onChange={(e) => { setQ(e.target.value); setData('part_id', null); }} className={`${input} min-h-14 text-lg`} /></Field>
            <ul className="max-h-[40vh] space-y-2 overflow-y-auto">
                {found.map((p) => (
                    <li key={p.id}><button type="button" aria-pressed={data.part_id === p.id} onClick={() => setData('part_id', data.part_id === p.id ? null : p.id)} className="w-full rounded-xl border-2 border-slate-300 bg-white p-3 text-left text-lg text-slate-900 aria-pressed:border-orange-700 aria-pressed:bg-orange-50">
                        {p.text}<span className="block text-base text-slate-700">{p.number}{p.fits && ' · fits this car'} · {p.here > 0 ? `${p.here} on the shelf` : 'not on the shelf'}</span></button></li>
                ))}
            </ul>
            {!picked && q.trim().length > 1 && <p className="text-base text-slate-800">Not in the list? Press Ask for it: the office reads “{q.trim()}”.</p>}
            <Field label="How many?" error={errors.qty}><input type="number" min="0.01" step="any" value={data.qty} onChange={(e) => setData('qty', e.target.value)} className={`${input} min-h-14 text-lg`} /></Field>
        </RecordDialog>
    );
}
