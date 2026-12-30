import { useEffect, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { Clock, Monitor, X } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import EntityLink from '@/Components/EntityLink';
import { Card, crumbs, navConfig, quiet } from '@/Components/Workshop/kit';
import Select from '@/Components/Select';
import { place } from '@/lib/local';

const NAMES = {
    booked: 'Booked today', to_start: 'Waiting to start', customer: 'Waiting for the customer', working: 'Being worked on',
    parts: 'Waiting for parts', waiting: 'Waiting: other reason', checking: 'Being checked', ready: 'Ready',
};
// Words beside the colour, so nobody has to know what a colour means.
const LIGHT = {
    late: ['border-l-red-600 bg-red-50', 'text-red-800', 'late'],
    soon: ['border-l-amber-500 bg-amber-50', 'text-amber-900', 'soon'],
    ok: ['border-l-green-600 bg-white', 'text-slate-800', ''],
};
const REFRESH = 60000;

const isToday = (d) => new Date(d).toDateString() === new Date().toDateString();
const when = (d) => new Date(d).toLocaleString(place(), isToday(d) ? { hour: '2-digit', minute: '2-digit' } : { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });

export default function BoardIndex({ board, mechanics, hoursADay, wall }) {
    const [who, setWho] = useState('');
    // The board keeps itself up to date while somebody is only looking at it.
    useEffect(() => {
        const t = setInterval(() => { if (!document.hidden) router.reload({ only: ['board', 'mechanics'] }); }, REFRESH);
        return () => clearInterval(t);
    }, []);

    const columns = Object.entries(board).map(([key, cards]) => [key, who ? cards.filter((c) => String(c.mechanic_id) === who) : cards]);
    const grid = (
        <div className={`grid gap-3 ${wall ? 'grid-flow-col auto-cols-fr' : 'sm:grid-cols-2 lg:grid-cols-3 2xl:grid-flow-col 2xl:auto-cols-fr 2xl:grid-cols-none'}`}>
            {columns.map(([key, cards]) => (
                <section key={key} aria-label={NAMES[key]} className="rounded-xl bg-slate-200 p-2">
                    <h2 className={`flex items-center justify-between px-2 py-2 font-semibold text-slate-900 ${wall ? 'text-xl' : 'text-base'}`}>{NAMES[key]}<span className="rounded-full bg-white px-2 text-sm">{cards.length}</span></h2>
                    <div className="space-y-2">{cards.map((c) => <Job key={c.id} c={c} wall={wall} />)}</div>
                    {cards.length === 0 && <p className="px-2 pb-3 text-sm text-slate-700">No cars</p>}
                </section>
            ))}
        </div>
    );

    if (wall) return <Wall>{grid}</Wall>;
    return (
        <ModuleLayout navConfig={navConfig} title="Today’s board" breadcrumbs={crumbs({ label: 'Today’s board' })}>
            <Head title="Today’s board" />
            <div className="mb-4 flex flex-wrap items-center gap-3">
                <label className="flex items-center gap-3 text-base text-slate-800">Mechanic
                    <Select value={who} onChange={(e) => setWho(e.target.value)} className="min-h-11 rounded-lg border border-slate-300 bg-white px-3 text-base">
                        <option value="">Everybody</option>{mechanics.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
                    </Select>
                </label>
                <Link href={route('workshop.board', { wall: 1 })} className={`${quiet} ml-auto`}><Monitor className="h-5 w-5" />Show on a wall screen</Link>
            </div>
            {grid}
            {mechanics.length > 0 && <div className="mt-5 max-w-3xl"><Load mechanics={mechanics} day={hoursADay} /></div>}
        </ModuleLayout>
    );
}

function Job({ c, wall }) {
    const [look, words, say] = LIGHT[c.light] ?? ['border-l-slate-300 bg-white', 'text-slate-800', ''];
    const open = () => router.visit(route('workshop.jobs.show', c.id));
    return (
        // The card opens the job; the links inside go to their own page (UI-13).
        <div role="link" tabIndex={0} onClick={open} onKeyDown={(e) => { if (e.key === 'Enter') open(); }}
            className={`cursor-pointer rounded-lg border border-l-4 border-slate-200 p-3 hover:border-orange-400 ${look} ${wall ? 'text-lg' : 'text-base'}`}>
            <div className={`font-mono font-semibold text-slate-900 ${wall ? 'text-2xl' : ''}`}>{c.plate ? <EntityLink type="vehicle" id={c.car_id} label={c.plate} /> : <EntityLink type="job" id={c.id} label={c.job_number} />}</div>
            {c.car && <div className="truncate text-slate-800">{c.car}</div>}
            <div className="truncate text-slate-800">{c.mechanic ? <EntityLink type="technician" id={c.mechanic_id} label={c.mechanic} /> : 'No mechanic yet'}</div>
            {!wall && c.customer && <div className="truncate"><EntityLink type="customer" id={c.customer_id} label={c.customer} /></div>}
            {(c.at || c.promised_at) && <div className={`mt-1 flex items-center gap-1.5 font-medium ${words}`}><Clock className="h-4 w-4" />{c.at ? `comes ${when(c.at)}` : `ready by ${when(c.promised_at)}`}{say && `, ${say}`}</div>}
        </div>
    );
}

function Load({ mechanics, day }) {
    return (
        <Card title="Who has how much work">
            <ul className="space-y-3">
                {mechanics.map((m) => {
                    const full = day > 0 && m.hours > day;
                    return (
                        <li key={m.id} className="grid grid-cols-[minmax(6rem,12rem)_1fr_auto] items-center gap-3 text-base text-slate-900">
                            <EntityLink type="technician" id={m.id} label={m.name} />
                            <span className="h-3 overflow-hidden rounded-full bg-slate-200"><span className={`block h-full ${full ? 'bg-amber-500' : 'bg-green-600'}`} style={{ width: `${day > 0 ? Math.min(100, (m.hours / day) * 100) : 0}%` }} /></span>
                            <span className="tabular-nums">{m.hours} of {day} hours · {m.jobs} {m.jobs === 1 ? 'job' : 'jobs'}{full && ' · more than a day'}</span>
                        </li>
                    );
                })}
            </ul>
        </Card>
    );
}

/** The whole screen, big letters, nothing to press but the way back. */
function Wall({ children }) {
    const [now, setNow] = useState(() => new Date());
    useEffect(() => { const t = setInterval(() => setNow(new Date()), 15000); return () => clearInterval(t); }, []);
    return (
        <main className="min-h-screen bg-slate-100 p-4">
            <Head title="Today’s board" />
            <header className="mb-4 flex items-center gap-4">
                <h1 className="text-2xl font-semibold text-slate-900">Today’s board</h1>
                <span className="ml-auto text-3xl font-semibold tabular-nums text-slate-900">{now.toLocaleTimeString(place(), { hour: '2-digit', minute: '2-digit' })}</span>
                <Link href={route('workshop.board')} className={quiet}><X className="h-5 w-5" />Close</Link>
            </header>
            {children}
        </main>
    );
}
