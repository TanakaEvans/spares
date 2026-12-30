import { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Bell, CarFront, ChevronLeft, ChevronRight, MessageCircle, Plus } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import ConfirmDialog from '@/Components/ConfirmDialog';
import EntityLink from '@/Components/EntityLink';
import RecordDialog from '@/Components/RecordDialog';
import StatusBadge from '@/Components/StatusBadge';
import { Card, Field, Notice, crumbs, input, navConfig, primary, quiet, useErrors } from '@/Components/Workshop/kit';
import Select from '@/Components/Select';
import FindRows from '@/Components/FindRows';
import { useCan } from '@/lib/can';
import { daysAfter, place, today } from '@/lib/local';

const keep = { preserveScroll: true };
const say = (d, o) => new Date(`${d}T00:00:00`).toLocaleDateString(place(), o);
const time = (d) => d.slice(11, 16);

export default function Bookings({ day, week, bookings, forgotten, tomorrow, technicians, manyBranches }) {
    const { can } = useCan();
    const errors = useErrors();
    const [changing, setChanging] = useState(null);
    const [away, setAway] = useState(null);
    const go = (d) => router.get(route('workshop.bookings.index'), { day: d }, { preserveState: true, preserveScroll: true });
    const toRemind = tomorrow.filter((b) => !b.reminded);
    const row = (b, late = false) => <Booking key={b.id} b={b} late={late} manyBranches={manyBranches} onChange={() => setChanging(b)} onAway={() => setAway(b)} />;

    return (
        <ModuleLayout navConfig={navConfig} title="Bookings" breadcrumbs={crumbs({ label: 'Bookings' })}>
            <Head title="Bookings" />
            <div className="max-w-5xl space-y-5">
                {errors.booking && <Notice tone="red">{errors.booking}</Notice>}
                <div className="flex flex-wrap items-center gap-2">
                    <button type="button" aria-label="The week before" onClick={() => go(daysAfter(day, -7))} className={quiet}><ChevronLeft className="h-5 w-5" /></button>
                    <button type="button" onClick={() => go(today())} className={quiet}>Today</button>
                    <button type="button" aria-label="The week after" onClick={() => go(daysAfter(day, 7))} className={quiet}><ChevronRight className="h-5 w-5" /></button>
                    {can('workshop.bookings.create') && <Link href={route('workshop.bookings.create', { day: day < today() ? today() : day })} className={`${primary} ml-auto`}><Plus className="h-5 w-5" />New booking</Link>}
                </div>
                <Week week={week} day={day} onPick={go} />

                {forgotten.length > 0 && (
                    <Card title="What happened to these?">
                        <p className="text-base text-slate-800">These cars were booked for an earlier day.</p>
                        <FindRows><ul className="divide-y divide-slate-200">{forgotten.map((b) => row(b, true))}</ul></FindRows>
                    </Card>
                )}
                <Card title={say(day, { weekday: 'long', day: 'numeric', month: 'long' })}>
                    {bookings.length === 0 && <p className="py-4 text-base text-slate-800">No cars are booked for this day.</p>}
                    <FindRows><ul className="divide-y divide-slate-200">{bookings.map((b) => row(b))}</ul></FindRows>
                </Card>
                {toRemind.length > 0 && can('workshop.bookings.reminded') && (
                    <Card title="Remind tomorrow’s customers">
                        <FindRows><ul className="divide-y divide-slate-200">
                            {toRemind.map((b) => (
                                <li key={b.id} className="flex flex-wrap items-center gap-3 py-3 text-base text-slate-900">
                                    <span className="min-w-0 flex-1 basis-52">{time(b.at)} · <EntityLink type="customer" id={b.customer_id} label={b.customer} /><span className="block text-sm text-slate-700">{b.car}{b.phone ? ` · ${b.phone}` : ' · no phone number'}</span></span>
                                    {b.whatsapp && <button type="button" className={quiet} onClick={() => { window.open(b.whatsapp, '_blank', 'noopener'); router.post(route('workshop.bookings.reminded', b.id), {}, keep); }}><MessageCircle className="h-5 w-5" />WhatsApp</button>}
                                    <button type="button" className={quiet} onClick={() => router.post(route('workshop.bookings.reminded', b.id), {}, keep)}><Bell className="h-5 w-5" />I called</button>
                                </li>
                            ))}
                        </ul></FindRows>
                    </Card>
                )}
            </div>
            {changing && <Change b={changing} technicians={technicians} onClose={() => setChanging(null)} />}
            <ConfirmDialog open={!!away} title="Cancel this booking?" message={`${away?.car ?? 'The car'} is not coming. The parts that were kept aside are free again.`} confirmLabel="Cancel the booking" cancelLabel="Keep it" destructive
                onConfirm={() => router.post(route('workshop.jobs.transition', away.id), { status: 'cancelled' }, { ...keep, onFinish: () => setAway(null) })} onCancel={() => setAway(null)} />
        </ModuleLayout>
    );
}

/** Seven days with the hours booked against the hours the mechanics have. */
export function Week({ week, day, onPick }) {
    return (
        <div className="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-7" role="group" aria-label="Choose a day">
            {week.map((d) => {
                const full = d.room > 0 && d.hours > d.room;
                return (
                    <button key={d.day} type="button" aria-pressed={d.day === day} onClick={() => onPick(d.day)}
                        className="flex flex-col rounded-xl border-2 border-slate-300 bg-white p-3 text-left hover:border-orange-400 aria-pressed:border-orange-700 aria-pressed:bg-orange-50">
                        <span className="block text-base font-semibold text-slate-900">{d.day === today() ? 'Today' : say(d.day, { weekday: 'short', day: 'numeric', month: 'short' })}</span>
                        <span className="block text-sm text-slate-800">{d.cars === 0 ? 'No cars' : `${d.cars} ${d.cars === 1 ? 'car' : 'cars'}`}</span>
                        {d.room > 0 && <>
                            <span className="mt-2 block h-2 overflow-hidden rounded-full bg-slate-200"><span className={`block h-full ${full ? 'bg-amber-500' : 'bg-green-600'}`} style={{ width: `${Math.min(100, (d.hours / d.room) * 100)}%` }} /></span>
                            <span className={`mt-1 block text-sm ${full ? 'font-medium text-amber-900' : 'text-slate-800'}`}>{full ? `Too full: ${d.hours} of ${d.room} hours` : `${d.hours} of ${d.room} hours`}</span>
                        </>}
                    </button>
                );
            })}
        </div>
    );
}

function Booking({ b, late, manyBranches, onChange, onAway }) {
    const { can } = useCan();
    const waiting = b.status === 'booked';
    const over = b.at < `${today()}T23:59` && new Date(b.at) < new Date();
    return (
        <li className="flex flex-wrap items-center gap-x-4 gap-y-3 py-4">
            <span className="w-24 text-lg font-semibold tabular-nums text-slate-900">{late && <span className="block text-sm font-normal">{say(b.at.slice(0, 10), { day: 'numeric', month: 'short' })}</span>}{time(b.at)}</span>
            <div className="min-w-0 flex-1 basis-60 text-base text-slate-900">
                <p className="font-semibold"><EntityLink type="vehicle" id={b.car_id} label={b.car ?? 'No car'} /></p>
                <p><EntityLink type="customer" id={b.customer_id} label={b.customer} />{b.phone && ` · ${b.phone}`}</p>
                <p className="text-slate-800">{[...b.kits, b.what].filter(Boolean).join(' · ')}</p>
                <p className="text-sm text-slate-700">{[b.hours && `${b.hours} hours`, b.mechanic, b.promised_at && `ready by ${time(b.promised_at)}`, manyBranches && b.branch].filter(Boolean).join(' · ')}</p>
                {waiting && b.parts > 0 && <p className={`text-sm ${b.parts_missing ? 'font-medium text-amber-900' : 'text-green-800'}`}>{b.parts_missing ? `${b.parts_missing} of ${b.parts} parts are not here yet` : 'All parts are kept aside'}</p>}
                {waiting && b.missed > 0 && <p className="text-sm font-medium text-amber-900">Did not come {b.missed} {b.missed === 1 ? 'time' : 'times'} before</p>}
            </div>
            {!waiting && <><StatusBadge status={b.status} /><Link href={route('workshop.jobs.show', b.id)} className={quiet}>Open {b.job_number}</Link></>}
            {waiting && (
                <div className="flex flex-wrap gap-2">
                    {can('workshop.bookings.here') && <button type="button" onClick={() => router.post(route('workshop.bookings.here', b.id))} className={primary}><CarFront className="h-5 w-5" />Car is here</button>}
                    {over && can('workshop.bookings.no-show') && <button type="button" onClick={() => router.post(route('workshop.bookings.no-show', b.id), {}, keep)} className={quiet}>Did not come</button>}
                    {can('workshop.bookings.update') && <button type="button" onClick={onChange} className={quiet}>Change</button>}
                    {can('workshop.jobs.transition') && <button type="button" onClick={onAway} className={quiet}>Cancel</button>}
                </div>
            )}
        </li>
    );
}

function Change({ b, technicians, onClose }) {
    const form = useForm({ drop_off_at: b.at, promised_at: b.promised_at ?? '', estimated_hours: b.hours ?? '', technician_id: b.mechanic_id ?? '', reported_fault: b.what ?? '' });
    const { data, setData, errors } = form;
    return (
        <RecordDialog open onClose={onClose} title="Change the booking" description={b.car} submitLabel="Save" processing={form.processing} dirty={form.isDirty}
            onSubmit={() => form.patch(route('workshop.bookings.update', b.id), { ...keep, onSuccess: onClose })}>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="When does the car come?" error={errors.drop_off_at ?? errors.booking}><input type="datetime-local" required value={data.drop_off_at} onChange={(e) => setData('drop_off_at', e.target.value)} className={input} /></Field>
                <Field label="Ready by" error={errors.promised_at}><input type="datetime-local" value={data.promised_at} onChange={(e) => setData('promised_at', e.target.value)} className={input} /></Field>
                <Field label="Hours of work" error={errors.estimated_hours}><input type="number" min="0.25" step="0.25" value={data.estimated_hours} onChange={(e) => setData('estimated_hours', e.target.value)} className={input} /></Field>
                <Field label="Mechanic" error={errors.technician_id}><Select value={data.technician_id} onChange={(e) => setData('technician_id', e.target.value)} className={input}><option value="">Not chosen yet</option>{technicians.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}</Select></Field>
            </div>
            <Field label="What for?" error={errors.reported_fault}><input maxLength={2000} value={data.reported_fault} onChange={(e) => setData('reported_fault', e.target.value)} className={input} /></Field>
        </RecordDialog>
    );
}
