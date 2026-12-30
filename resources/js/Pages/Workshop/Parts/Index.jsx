import { useRef, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { Check, PackageCheck, ScanBarcode } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import ConfirmDialog from '@/Components/ConfirmDialog';
import EmptyState from '@/Components/EmptyState';
import EntityLink from '@/Components/EntityLink';
import StatusBadge from '@/Components/StatusBadge';
import BuyForJob from '@/Components/Workshop/BuyForJob';
import { crumbs, input, navConfig, Notice, Pills, primary, quiet, useErrors } from '@/Components/Workshop/kit';
import FindRows from '@/Components/FindRows';
import { useCan, useFeatures } from '@/lib/can';
import { place } from '@/lib/local';

const waited = (at) => {
    const m = Math.max(0, Math.round((Date.now() - new Date(at)) / 60000));
    return m < 60 ? `${m} min` : m < 2880 ? `${Math.round(m / 60)} hours` : `${Math.round(m / 1440)} days`;
};
const when = (at) => new Date(at).toLocaleString(place(), { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });

export default function PartsForJobs({ lines, manyBranches }) {
    const { can } = useCan();
    const shelves = useFeatures().has('stock.shelves'); // without our own shelves there is no list What to order
    const errors = useErrors();
    const [show, setShow] = useState('hand');
    const [found, setFound] = useState(null); // ids of the lines the scan points at
    const [none, setNone] = useState('');
    const [buy, setBuy] = useState(null);
    const [drop, setDrop] = useState(null);
    const [busy, setBusy] = useState(false);
    const scan = useRef(null);

    const mayHand = can('workshop.parts.hand-over');
    const post = (name, line, data = {}) => router.post(route(name, line.id), data, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setDrop(null); setFound(null); scan.current?.focus(); } });
    const groups = { hand: lines.filter((l) => l.enough), short: lines.filter((l) => !l.enough && l.status !== 'wanted'), wanted: lines.filter((l) => !l.enough && l.status === 'wanted') };
    const rows = found ? lines.filter((l) => found.includes(l.id)) : groups[show];

    /** One waiting line with this code: hand it over. More than one: show them and let the storeman choose. */
    function scanned(e) {
        e.preventDefault();
        const code = scan.current.value.trim().toLowerCase();
        scan.current.value = '';
        setNone('');
        if (!code) return setFound(null);
        const hits = lines.filter((l) => l.codes.some((c) => c.toLowerCase() === code) || l.job_number.toLowerCase() === code || (l.car ?? '').toLowerCase().replace(/\s/g, '') === code.replace(/\s/g, ''));
        const byPart = hits.length === 1 && hits[0].codes.some((c) => c.toLowerCase() === code);
        if (hits.length === 0) { setFound(null); setNone(code.toUpperCase()); } else if (byPart && hits[0].enough && mayHand) post('workshop.parts.hand-over', hits[0]);
        else setFound(hits.map((l) => l.id));
    }

    return (
        <ModuleLayout navConfig={navConfig} title="Parts for jobs" breadcrumbs={crumbs({ label: 'Parts for jobs' })}>
            <Head title="Parts for jobs" />
            <div className="space-y-5">
                {(errors.part || errors.status) && <Notice tone="red">{errors.part || errors.status}</Notice>}
                <form onSubmit={scanned} className="relative max-w-2xl">
                    <ScanBarcode aria-hidden className="pointer-events-none absolute left-3 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-600" />
                    <input ref={scan} autoFocus aria-label="Scan a part" placeholder="Scan the part to hand it over, or type a job number or number plate" className={`${input} pl-10`} />
                </form>
                {none && <Notice>No job waits for <b className="font-semibold">{none}</b>.</Notice>}
                <div className="flex flex-wrap items-center gap-3">
                    <Pills label="Show" value={found ? null : show} onPick={(v) => { setFound(null); setShow(v); }} items={[['hand', `To hand over (${groups.hand.length})`], ['short', `Not on the shelf (${groups.short.length})`], ['wanted', `On the way (${groups.wanted.length})`]]} />
                    {found && <button type="button" onClick={() => setFound(null)} className={quiet}>Show everything</button>}
                </div>

                {rows.length === 0 ? (
                    <div className="rounded-xl border border-slate-200 bg-white"><EmptyState icon={PackageCheck} title={{ hand: 'Nothing to hand over', short: 'Nothing is missing', wanted: 'Nothing is on the way' }[show]} message="Parts that mechanics ask for on a job card show here." /></div>
                ) : (
                    <FindRows><ul className="divide-y divide-slate-200 rounded-xl border border-slate-200 bg-white">
                        {rows.map((l) => (
                            <li key={l.id} className="flex flex-wrap items-center gap-x-6 gap-y-3 px-5 py-4 text-base">
                                <div className="min-w-0 flex-1 basis-72">
                                    <p className="text-lg text-slate-900"><b className="font-semibold tabular-nums">{l.qty} ×</b> {l.description}</p>
                                    <p className="text-slate-700"><EntityLink type="part" id={l.part_id} label={l.part_number} mono />{l.shelf && <> · shelf <b className="font-semibold text-slate-900">{l.shelf}</b></>} · {l.on_shelf} here</p>
                                    {l.status === 'wanted' && !l.enough && <p className="font-medium text-amber-900">{l.from_branch ? (l.from_branch.sent ? `${l.from_branch.name} has sent it` : `${l.from_branch.name} is asked to send it`) : l.on_order > 0 ? 'Ordered from the supplier' : 'On the list What to order'}</p>}
                                </div>
                                <div className="basis-56 text-slate-800">
                                    <p><EntityLink type="job" id={l.job_id} label={l.job_number} mono className="font-semibold" />{l.car && <> · <EntityLink type="vehicle" id={l.car_id} label={l.car} mono /></>}</p>
                                    <p className="text-slate-700">{l.mechanic ? <EntityLink type="technician" id={l.mechanic_id} label={l.mechanic} /> : l.asked_by ?? 'No mechanic yet'} · waits {waited(l.asked_at)}</p>
                                    {l.promised_at && <p className={new Date(l.promised_at) < new Date() ? 'font-medium text-red-800' : 'text-slate-700'}>{l.booked ? 'Booked for' : 'Promised'} {when(l.promised_at)}</p>}
                                    {manyBranches && <p className="text-slate-700">{l.branch}</p>}
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    {l.status === 'arrived' && <StatusBadge status="arrived" />}
                                    {l.enough && !l.booked && mayHand && <button type="button" disabled={busy} onClick={() => post('workshop.parts.hand-over', l)} className={primary}><Check className="h-5 w-5" />Hand over</button>}
                                    {!l.enough && (l.status !== 'wanted') && can('workshop.jobs.parts.order') && shelves && <button type="button" disabled={busy} onClick={() => post('workshop.jobs.parts.order', l)} className={primary}>Order it</button>}
                                    {!l.enough && !l.from_branch && !(l.on_order > 0) && can('workshop.jobs.parts.ask-branch') && l.others.map((b) => <button key={b.id} type="button" disabled={busy} onClick={() => post('workshop.jobs.parts.ask-branch', l, { branch_id: b.id })} className={quiet}>Ask {b.name} ({b.qty} there)</button>)}
                                    {!l.enough && can('workshop.parts.bought') && <button type="button" onClick={() => setBuy(l)} className={quiet}>I bought it</button>}
                                    {can('workshop.parts.cancel-any') && <button type="button" onClick={() => setDrop(l)} className={quiet}>Not needed</button>}
                                </div>
                            </li>
                        ))}
                    </ul></FindRows>
                )}
            </div>
            <BuyForJob open={!!buy} line={buy} job={buy ? { id: buy.job_id, job_number: buy.job_number } : {}} onClose={() => setBuy(null)} />
            <ConfirmDialog open={!!drop} title="This part is not needed?" message={drop ? `${drop.qty} × ${drop.description} for job ${drop.job_number} leaves this list.${drop.on_order > 0 ? ' It is ordered already: it comes into your stock.' : ''}` : ''} confirmLabel="Not needed" cancelLabel="Keep it" processing={busy} onConfirm={() => post('workshop.jobs.parts.not-needed', drop)} onCancel={() => setDrop(null)} />
        </ModuleLayout>
    );
}
