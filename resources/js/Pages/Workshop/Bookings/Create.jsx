import { useEffect, useState } from 'react';
import { Head, useForm } from '@inertiajs/react';
import { X } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import CarPicker from '@/Components/CarPicker';
import KitDialog from '@/Components/Kits/KitDialog';
import MoneyDisplay from '@/Components/MoneyDisplay';
import UnsavedChanges from '@/Components/UnsavedChanges';
import { Card, Field, crumbs, input, navConfig, primary, quiet } from '@/Components/Workshop/kit';
import Select from '@/Components/Select';
import { Week } from './Index';
import { useCan } from '@/lib/can';

/** Which car, what for, and when. */
export default function NewBooking({ branch, day, what, vehicle: chosen, makes, technicians, week, vatRate, kits }) {
    const { can } = useCan();
    const form = useForm({ vehicle_id: chosen?.id ?? '', reported_fault: what, kit: null, drop_off_at: `${day}T08:00`, promised_at: '', estimated_hours: 1, technician_id: '' });
    const { data, setData, errors, processing } = form;
    const [vehicle, setVehicle] = useState(chosen);
    const [choosing, setChoosing] = useState(null);
    const [kit, setKit] = useState(null);
    const kitsHere = kits && can('sales.kits.lookup') && can('sales.kits.work-out');

    const pickKit = ({ kit_id, level, qty, picks, work }) => {
        const hours = (work.labour ?? []).reduce((n, l) => n + Number(l.hours || 0), 0);
        setKit({ name: work.name, incl: work.incl });
        setData((d) => ({ ...d, kit: { kit_id, level, qty, picks }, estimated_hours: hours > 0 ? hours : d.estimated_hours }));
        setChoosing(null);
    };

    return (
        <ModuleLayout navConfig={navConfig} title="New booking" breadcrumbs={crumbs({ label: 'Bookings', href: route('workshop.bookings.index') }, { label: 'New booking' })}>
            <Head title="New booking" />
            <UnsavedChanges when={form.isDirty && !processing} />
            <form onSubmit={(e) => { e.preventDefault(); form.post(route('workshop.bookings.store')); }} className="max-w-3xl space-y-5">
                <Card>
                    <div className="space-y-5">
                        <Field2 label="Which car?" error={errors.vehicle_id}><CarPicker value={vehicle} makes={makes} onChange={(v) => { setVehicle(v); setData('vehicle_id', v?.id ?? ''); }} /></Field2>
                        {kitsHere && (
                            <Field2 label="A service kit" error={errors.kit}>
                                {kit ? (
                                    <p className="flex min-h-11 items-center gap-3 rounded-lg border border-slate-300 px-3 text-base text-slate-900"><span className="flex-1">{kit.name} · <MoneyDisplay amount={kit.incl} /></span>
                                        <button type="button" onClick={() => { setKit(null); setData('kit', null); }} aria-label="Take the kit off" className="rounded p-2 text-slate-700 hover:text-red-700"><X className="h-5 w-5" /></button></p>
                                ) : <KitSearch onPick={(k) => setChoosing({ kit_id: k.id, name: k.name })} />}
                                <p className="mt-1 text-sm text-slate-700">Its parts are kept aside for this car. What is missing goes on What to order.</p>
                            </Field2>
                        )}
                        <Field label={kitsHere ? 'Something else to do' : 'What does it come for?'} error={errors.reported_fault}><textarea rows={2} maxLength={2000} value={data.reported_fault} onChange={(e) => setData('reported_fault', e.target.value)} className={`${input} py-2`} /></Field>
                    </div>
                </Card>
                <Card title={`When? (${branch.name})`}>
                    <div className="space-y-5">
                        <Week week={week} day={data.drop_off_at.slice(0, 10)} onPick={(d) => setData('drop_off_at', `${d}T${data.drop_off_at.slice(11) || '08:00'}`)} />
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="When does the car come?" error={errors.drop_off_at}><input type="datetime-local" required value={data.drop_off_at} onChange={(e) => setData('drop_off_at', e.target.value)} className={input} /></Field>
                            <Field label="Ready by (may stay empty)" error={errors.promised_at}><input type="datetime-local" value={data.promised_at} onChange={(e) => setData('promised_at', e.target.value)} className={input} /></Field>
                            <Field label="About how many hours of work?" error={errors.estimated_hours}><input type="number" min="0.25" step="0.25" value={data.estimated_hours} onChange={(e) => setData('estimated_hours', e.target.value)} className={input} /></Field>
                            <Field label="Mechanic (may stay empty)" error={errors.technician_id}><Select value={data.technician_id} onChange={(e) => setData('technician_id', e.target.value)} className={input}><option value="">Not chosen yet</option>{technicians.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}</Select></Field>
                        </div>
                    </div>
                </Card>
                <div className="flex justify-end gap-3">
                    <button type="button" onClick={() => window.history.back()} className={quiet}>Back</button>
                    <button type="submit" disabled={processing || !vehicle} title={vehicle ? undefined : 'Choose or add the car first'} className={primary}>Book the car</button>
                </div>
            </form>
            <KitDialog kit={choosing} customerId={vehicle?.customer_id} branchId={branch.id} vatRate={vatRate} withLabour submitLabel="Use this kit" onClose={() => setChoosing(null)} onDone={pickKit} />
        </ModuleLayout>
    );
}

/** A label above something that has its own buttons, so not a <label>. */
function Field2({ label, error, children }) {
    return <div><span className="mb-1 block text-base font-medium text-slate-800">{label}</span>{children}{error && <span role="alert" className="mt-1 block text-base text-red-700">{error}</span>}</div>;
}

function KitSearch({ onPick }) {
    const [q, setQ] = useState('');
    const [found, setFound] = useState([]);
    useEffect(() => {
        if (q.trim().length < 2) { setFound([]); return undefined; }
        const t = setTimeout(async () => { try { setFound((await window.axios.get(route('sales.kits.lookup', { q }))).data.kits ?? []); } catch { /* keep the last list */ } }, 200);
        return () => clearTimeout(t);
    }, [q]);
    return (
        <div className="relative">
            <input value={q} onChange={(e) => setQ(e.target.value)} aria-label="Search a service kit" placeholder="Search a kit, for example: minor service" className={input} />
            {found.length > 0 && <ul className="absolute z-20 mt-1 w-full overflow-hidden rounded-lg border border-slate-300 bg-white shadow-lg">{found.map((k) => <li key={k.id}><button type="button" onClick={() => { onPick(k); setQ(''); }} className="flex min-h-11 w-full items-center gap-3 px-4 text-left text-base text-slate-900 hover:bg-orange-50"><span className="flex-1">{k.name}</span><MoneyDisplay amount={k.from} /></button></li>)}</ul>}
        </div>
    );
}
