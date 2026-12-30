import { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import { CalendarClock, CalendarDays, CarFront, IdCard, Pencil, Plus, Receipt, ShieldCheck, ShoppingCart, Wrench } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import CustomerSearch from '@/Components/CustomerSearch';
import EntityLink from '@/Components/EntityLink';
import MoneyDisplay from '@/Components/MoneyDisplay';
import RecordDialog from '@/Components/RecordDialog';
import StatusBadge from '@/Components/StatusBadge';
import { AdvisedWork } from '@/Components/Workshop/Estimates';
import CarFields from '@/Components/Workshop/CarFields';
import { Card, Field, crumbs, day, input, km, link, navConfig, primary, quiet } from '@/Components/Workshop/kit';
import FindRows from '@/Components/FindRows';
import { today } from '@/lib/local';
import { useCan } from '@/lib/can';

const LOOK = { visit: ['bg-orange-100 text-orange-800', Wrench], bought: ['bg-sky-100 text-sky-800', ShoppingCart], claim: ['bg-purple-100 text-purple-800', ShieldCheck], note: ['bg-slate-200 text-slate-800', CarFront] };

export default function VehicleShow({ vehicle, timeline, kilometres, makes, advised = [] }) {
    const { can } = useCan();
    const [editing, setEditing] = useState(false);
    const last = kilometres[kilometres.length - 1]?.km ?? null;
    const lower = kilometres.filter((k) => k.lower);
    const makeModel = [vehicle.make, vehicle.model].filter(Boolean).join(' ');

    return (
        <ModuleLayout navConfig={navConfig} title={vehicle.registration} breadcrumbs={crumbs({ label: 'Cars', href: route('workshop.vehicles.index') }, { label: vehicle.registration })}>
            <Head title={vehicle.registration} />
            <div className="max-w-5xl space-y-5">
                <Card>
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="space-y-1 text-base text-slate-700">
                            <h1 className="font-mono text-2xl font-semibold text-slate-900">{vehicle.registration}</h1>
                            <p>{makeModel ? <EntityLink type="model" id={vehicle.model_id} label={makeModel} className="font-medium" /> : 'Make and model not filled in'}
                                {[vehicle.variant, vehicle.year, vehicle.colour].filter(Boolean).map((x) => ` · ${x}`)}{vehicle.engine_code && <> · engine <EntityLink type="engine" label={vehicle.engine_code} mono /></>}</p>
                            <p>Owner: {vehicle.customer ? <EntityLink type="customer" id={vehicle.customer.id} label={vehicle.customer.name} className="font-medium" /> : '—'}{vehicle.customer?.phone && ` · ${vehicle.customer.phone}`}</p>
                            {vehicle.vin && <p>VIN <span className="font-mono">{vehicle.vin}</span></p>}
                            {vehicle.notes && <p className="whitespace-pre-line">{vehicle.notes}</p>}
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {can('workshop.vehicles.update') && <button type="button" onClick={() => setEditing(true)} className={quiet}><Pencil className="h-5 w-5" />Change</button>}
                            {can('workshop.bookings.create') && <Link href={route('workshop.bookings.create', { vehicle_id: vehicle.id })} className={quiet}><CalendarDays className="h-5 w-5" />Book a day</Link>}
                            {can('workshop.jobs.create') && <Link href={route('workshop.jobs.create', { vehicle_id: vehicle.id })} className={primary}><Plus className="h-5 w-5" />New job</Link>}
                        </div>
                    </div>
                    <dl className="mt-5 grid gap-3 sm:grid-cols-3">
                        <Due icon={CalendarClock} label="Next service due" late={(vehicle.next_service_date && vehicle.next_service_date < today()) || (vehicle.next_service_km && last >= vehicle.next_service_km)}
                            value={[vehicle.next_service_date && day(vehicle.next_service_date), vehicle.next_service_km && km(vehicle.next_service_km)].filter(Boolean).join(' or ') || 'Not known yet'} />
                        <Due icon={IdCard} label="Licence disc runs out" late={vehicle.licence_expiry && vehicle.licence_expiry < today()} value={vehicle.licence_expiry ? day(vehicle.licence_expiry) : 'Not known yet'} />
                        <Due icon={CarFront} label="Kilometres at the last visit" value={km(last)} />
                    </dl>
                    {lower.length > 0 && <p className="mt-3 text-base text-amber-900">The kilometres went down on {lower.map((k) => `${day(k.date)} (${km(k.km)})`).join(', ')}. The clock may have been changed.</p>}
                </Card>

                <AdvisedWork advised={advised} />

                <section aria-label="Everything that happened to this car">
                    <h2 className="mb-3 text-lg font-semibold text-slate-900">Everything that happened to this car</h2>
                    {timeline.length === 0 && <Card><p className="py-6 text-center text-base text-slate-700">Nothing yet. The first job on this car shows here.</p></Card>}
                    <ol className="space-y-3">
                        {timeline.map((r, i) => <Entry key={i} r={r} mayClaim={can('workshop.warranty.store')} />)}
                    </ol>
                </section>
                {kilometres.length > 1 && <Kilometres rows={kilometres} />}
            </div>
            {editing && <EditCar vehicle={vehicle} makes={makes} onClose={() => setEditing(false)} />}
        </ModuleLayout>
    );
}

function Due({ icon: Icon, label, value, late }) {
    return (
        <div className={`rounded-lg border px-4 py-3 ${late ? 'border-red-300 bg-red-50' : 'border-slate-200'}`}>
            <dt className="flex items-center gap-2 text-sm text-slate-700"><Icon className="h-4 w-4" />{label}</dt>
            <dd className={`mt-1 text-base font-semibold ${late ? 'text-red-800' : 'text-slate-900'}`}>{value}{late && ' · now'}</dd>
        </div>
    );
}

function Entry({ r, mayClaim }) {
    const [look, Icon] = LOOK[r.kind];
    return (
        <li className="flex gap-4 rounded-xl border border-slate-200 bg-white p-4">
            <span className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-full ${look}`}><Icon className="h-5 w-5" /></span>
            <div className="min-w-0 flex-1 space-y-1 text-base text-slate-800">
                <p className="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <strong className="font-semibold">{day(r.date)}</strong>
                    {r.km !== null && r.km !== undefined && <span>{km(r.km)}</span>}
                    {r.kind === 'visit' && <EntityLink type="job" id={r.job_id} label={r.job_number} mono />}
                    {r.kind === 'visit' && !['invoiced', 'closed'].includes(r.status) && <StatusBadge status={r.status} />}
                    {r.kind === 'bought' && <span>Bought over the counter</span>}
                    {r.kind === 'claim' && <>Claim <EntityLink type="warranty_claim" id={r.claim_id} label={r.claim_number} mono /><StatusBadge status={r.status} /></>}
                    {r.comeback_of && <span className="rounded-full bg-red-100 px-2 text-sm text-red-900">Came back after <EntityLink type="job" id={r.comeback_of.id} label={r.comeback_of.job_number} mono /></span>}
                    {r.invoice_id && <span className="ml-auto inline-flex items-center gap-1.5"><Receipt className="h-4 w-4 text-slate-600" /><EntityLink type="invoice" id={r.invoice_id} label={r.invoice_number} mono /> <MoneyDisplay amount={r.total} /></span>}
                </p>
                {r.fault && <p>{r.kind === 'claim' ? 'Fault' : 'Asked for'}: {r.fault}</p>}
                {r.work && <p>Done: {r.work}</p>}
                {r.labour?.length > 0 && <p className="text-slate-700">{r.labour.join(' · ')}</p>}
                {r.no_charge && <p className="text-slate-700">Free of charge: {r.no_charge}</p>}
                {r.parts?.length > 0 && (
                    <ul className="flex flex-wrap gap-x-4 gap-y-1 text-slate-700">
                        {r.parts.map((p, i) => <li key={i}>{p.qty} × <EntityLink type="part" id={p.id} label={p.number ?? p.description} mono={!!p.number} /> {p.number && p.description}</li>)}
                    </ul>
                )}
                {r.technician && <p className="text-slate-700">Mechanic: <EntityLink type="technician" id={r.technician_id} label={r.technician} /></p>}
                {r.kind === 'visit' && r.parts?.length > 0 && mayClaim && <Link href={route('workshop.warranty.index', { find: r.job_number })} className={link}>A part of this visit failed</Link>}
            </div>
        </li>
    );
}

/** Each reading as a bar, so a lower one is easy to see. */
function Kilometres({ rows }) {
    const most = Math.max(...rows.map((r) => r.km), 1);
    return (
        <Card title="Kilometres over time">
            <FindRows><ul className="space-y-2">
                {rows.map((r, i) => (
                    <li key={i} className="flex items-center gap-3 text-base">
                        <span className="w-28 shrink-0 text-slate-700">{day(r.date)}</span>
                        <span className="h-3 flex-1 rounded bg-slate-100"><span className={`block h-3 rounded ${r.lower ? 'bg-red-600' : 'bg-orange-600'}`} style={{ width: `${Math.max(1, (r.km / most) * 100)}%` }} /></span>
                        <span className={`w-36 shrink-0 text-right tabular-nums ${r.lower ? 'font-semibold text-red-800' : 'text-slate-900'}`}>{km(r.km)}{r.lower && ' · lower'}</span>
                    </li>
                ))}
            </ul></FindRows>
        </Card>
    );
}

function EditCar({ vehicle, makes, onClose }) {
    const form = useForm(Object.fromEntries(['registration', 'vin', 'make_id', 'model_id', 'year', 'engine_code', 'colour', 'notes', 'next_service_date', 'next_service_km', 'licence_expiry'].map((k) => [k, vehicle[k] ?? ''])));
    const [owner, setOwner] = useState(vehicle.customer);
    const { data, setData, errors } = form;
    const text = (k, label, more = {}) => <Field label={label} error={errors[k]}><input value={data[k]} onChange={(e) => setData(k, ['registration', 'vin'].includes(k) ? e.target.value.toUpperCase() : e.target.value)} className={input} {...more} /></Field>;

    function save() {
        form.transform((d) => ({ ...Object.fromEntries(Object.entries(d).map(([k, v]) => [k, v === '' ? null : v])), customer_id: owner?.id }));
        form.patch(route('workshop.vehicles.update', vehicle.id), { preserveScroll: true, onSuccess: onClose });
    }

    return (
        <RecordDialog open onClose={onClose} onSubmit={save} processing={form.processing} dirty={form.isDirty} size="lg" title={`Change ${vehicle.registration}`} submitLabel="Save car" submitDisabled={!data.registration || !owner}>
            <div className="grid max-h-[60vh] gap-4 overflow-y-auto p-1 sm:grid-cols-2">
                {text('registration', 'Number plate', { maxLength: 20 })}
                <div><span className="mb-1 block text-base font-medium text-slate-800">Owner</span><CustomerSearch value={owner} onChange={setOwner} />{errors.customer_id && <p role="alert" className="text-red-700">{errors.customer_id}</p>}</div>
                <CarFields data={data} set={(k, v) => setData((d) => ({ ...d, [k]: v }))} errors={errors} makes={makes} />
                {text('year', 'Year', { type: 'number', min: 1950 })}
                {text('colour', 'Colour', { maxLength: 40 })}
                {text('next_service_date', 'Next service on', { type: 'date' })}
                {text('next_service_km', 'Next service at (km)', { type: 'number', min: 0 })}
                {text('licence_expiry', 'Licence disc runs out on', { type: 'date' })}
                {text('engine_code', 'Engine code', { maxLength: 30 })}
                {text('vin', 'VIN (17 characters)', { maxLength: 17 })}
                <Field label="Note" error={errors.notes}><textarea rows={2} value={data.notes} onChange={(e) => setData('notes', e.target.value)} className={`${input} py-2`} /></Field>
            </div>
        </RecordDialog>
    );
}
