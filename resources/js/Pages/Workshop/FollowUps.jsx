import { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { CalendarDays, MessageCircle, Phone, Smile, Frown } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import ConfirmDialog from '@/Components/ConfirmDialog';
import EntityLink from '@/Components/EntityLink';
import MoneyDisplay from '@/Components/MoneyDisplay';
import RecordDialog from '@/Components/RecordDialog';
import { Card, Field, Notice, Pills, crumbs, day, input, km, navConfig, quiet, useErrors } from '@/Components/Workshop/kit';
import FindRows from '@/Components/FindRows';
import { useCan } from '@/lib/can';

const EMPTY = { service: 'No car is due for a service.', advised: 'No advised work is open.', how: 'Nobody to ask today.', licence: 'No licence disc runs out soon.' };

/** Whose car is due, what we advised, how it was. A person sends each message. */
export default function FollowUps({ show, tabs, due, asked, total }) {
    const errors = useErrors();
    const [problem, setProblem] = useState(null);
    const [never, setNever] = useState(null);
    const row = (r) => <Row key={r.key} r={r} kind={show} onProblem={() => setProblem(r)} onNever={() => setNever(r)} />;
    return (
        <ModuleLayout navConfig={navConfig} title="Follow-ups" breadcrumbs={crumbs({ label: 'Follow-ups' })}>
            <Head title="Follow-ups" />
            <div className="max-w-5xl space-y-5">
                {errors.follow_up && <Notice tone="red">{errors.follow_up}</Notice>}
                <Pills label="Which list?" items={tabs.map((t) => [t.key, t.count ? `${t.label} (${t.count})` : t.label])} value={show} onPick={(k) => router.get(route('workshop.follow-ups.index'), { show: k }, { preserveScroll: true })} />
                <Card title={tabs.find((t) => t.key === show).label}>
                    {due.length === 0 && <p className="py-4 text-base text-slate-800">{EMPTY[show]}</p>}
                    <FindRows><ul className="divide-y divide-slate-200">{due.map(row)}</ul></FindRows>
                    {total > due.length && <p className="pt-3 text-base text-slate-800">These are the first {due.length} of {total}. The others follow when these are done.</p>}
                </Card>
                {asked.length > 0 && <Card title="Asked already"><FindRows><ul className="divide-y divide-slate-200">{asked.map(row)}</ul></FindRows></Card>}
            </div>
            {problem && <Problem r={problem} onClose={() => setProblem(null)} />}
            <ConfirmDialog open={!!never} title={`Never ask ${never?.customer} again?`} message="This customer goes off all four lists. You can change it on the customer's page." confirmLabel="Never ask again" cancelLabel="Keep asking"
                onConfirm={() => router.post(route('workshop.follow-ups.never', never.customer_id), {}, { preserveScroll: true, onFinish: () => setNever(null) })} onCancel={() => setNever(null)} />
        </ModuleLayout>
    );
}

function Row({ r, kind, onProblem, onNever }) {
    const { can } = useCan();
    const may = can('workshop.follow-ups.contact');
    const say = (answer, channel = null) => router.post(route('workshop.follow-ups.contact', r.vehicle_id), { kind, answer, channel, job_id: r.job_id }, { preserveScroll: true });
    return (
        <li className="space-y-3 py-4 text-base text-slate-900">
            <div className="flex flex-wrap items-start gap-x-6 gap-y-1">
                <div className="min-w-0 flex-1 basis-64">
                    <p className="font-semibold"><EntityLink type="vehicle" id={r.vehicle_id} label={r.car} /></p>
                    <p><EntityLink type="customer" id={r.customer_id} label={r.customer} />{r.phone ? ` · ${r.phone}` : ' · no phone number'}</p>
                </div>
                <div className="min-w-0 flex-1 basis-64">
                    {kind === 'advised' ? r.advised.map((a) => <p key={a.id} className={a.priority === 'safety' ? 'font-medium text-red-800' : ''}>{a.description} · {a.says}{a.amount > 0 && <> · <MoneyDisplay amount={a.amount} /></>}</p>)
                        : <p className={r.late ? 'font-medium text-amber-900' : ''}>{{ service: `${r.work}: ${r.late ? 'was due' : 'due'} ${day(r.date)}`, licence: `${r.late ? 'Ran out' : 'Runs out'} on ${day(r.date)}`, how: `Finished ${day(r.date)}: ${r.work}` }[kind]}{r.km ? ` (at ${km(r.km)})` : ''}</p>}
                    {r.job_id && <EntityLink type="job" id={r.job_id} label={r.job_number} mono />}
                    {r.asked && <p className="text-sm text-slate-700">Asked on {day(r.asked.on)}{r.asked.by && ` by ${r.asked.by}`}</p>}
                </div>
            </div>
            <div className="flex flex-wrap gap-2">
                {may && r.whatsapp && <button type="button" className={quiet} onClick={() => { window.open(r.whatsapp, '_blank', 'noopener'); say('asked', 'whatsapp'); }}><MessageCircle className="h-5 w-5" />WhatsApp</button>}
                {may && kind !== 'how' && <button type="button" className={quiet} onClick={() => say('asked', 'phone')}><Phone className="h-5 w-5" />I called</button>}
                {may && kind === 'how' && <><button type="button" className={quiet} onClick={() => say('happy', 'phone')}><Smile className="h-5 w-5" />Happy</button><button type="button" className={quiet} onClick={onProblem}><Frown className="h-5 w-5" />A problem</button></>}
                {kind !== 'how' && can('workshop.bookings.create') && <Link href={route('workshop.bookings.create', { vehicle_id: r.vehicle_id, what: r.work })} className={quiet}><CalendarDays className="h-5 w-5" />Book them in</Link>}
                {may && !r.asked && kind !== 'how' && <button type="button" className={quiet} onClick={() => say('not_now')}>Not now</button>}
                {can('workshop.follow-ups.never') && <button type="button" onClick={onNever} className="min-h-11 rounded-lg px-3 text-base text-slate-700 hover:bg-slate-100">Never ask again</button>}
            </div>
        </li>
    );
}

function Problem({ r, onClose }) {
    const form = useForm({ kind: 'how', answer: 'problem', channel: 'phone', job_id: r.job_id, note: '' });
    return (
        <RecordDialog open onClose={onClose} title={`${r.car}: what is wrong?`} submitLabel="Tell the workshop" processing={form.processing} dirty={form.isDirty} submitDisabled={!form.data.note.trim()}
            onSubmit={() => form.post(route('workshop.follow-ups.contact', r.vehicle_id), { preserveScroll: true, onSuccess: onClose })}>
            <Field label="What does the customer say?" error={form.errors.note}><textarea autoFocus rows={3} maxLength={900} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} className={`${input} py-2`} /></Field>
            <p className="text-base text-slate-700">It shows in yellow on the job. Does the car come back? Book it in; the job card asks whether it is the same problem.</p>
        </RecordDialog>
    );
}
