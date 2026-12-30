import { useEffect, useRef, useState } from 'react';
import { CarFront, Plus, Search, X } from 'lucide-react';
import CustomerSearch from '@/Components/CustomerSearch';
import FormField from '@/Components/FormField';
import { DiscNote, isDisc, readDisc } from '@/Components/Workshop/LicenceDisc';
import CarFields from '@/Components/Workshop/CarFields';
import { useCan } from '@/lib/can';

const input = 'w-full rounded-lg border border-slate-300 px-3 py-2 text-sm';

/** Find a car by number plate or owner, or add it on the spot. `value` is {id, registration, label, customer_id, customer} or null. */
export default function CarPicker({ value, onChange, makes = [] }) {
    const { can } = useCan();
    const [query, setQuery] = useState('');
    const [results, setResults] = useState(null);
    const [adding, setAdding] = useState(false);
    const timer = useRef(null);
    const [disc, setDisc] = useState(null); // what a scanned licence disc said about a car we do not know
    const [wrong, setWrong] = useState('');

    useEffect(() => {
        clearTimeout(timer.current);
        if (query.trim().length < 2) { setResults(null); return undefined; }
        timer.current = setTimeout(async () => {
            if (isDisc(query)) {
                const found = await readDisc(query);
                setQuery(''); setResults(null); setWrong(found.error ?? '');
                if (found.vehicle) choose(found.vehicle);
                else if (found.car && can('workshop.vehicles.store')) { setDisc(found.car); setAdding(true); }
                return;
            }
            setWrong('');
            try { setResults((await window.axios.get(route('workshop.jobs.vehicle-lookup', { q: query }))).data.vehicles ?? []); } catch { /* keep the last list */ }
        }, isDisc(query) ? 400 : 200);
        return () => clearTimeout(timer.current);
    }, [query]);

    function choose(v) { onChange(v); setQuery(''); setResults(null); setAdding(false); setDisc(null); }

    if (value) {
        return (
            <div className="flex items-center justify-between rounded-lg border border-slate-300 px-3 py-2">
                <span className="flex items-center gap-2 text-sm text-slate-800"><CarFront className="h-4 w-4 text-slate-600" />{value.label} <span className="text-slate-600">· {value.customer}</span></span>
                <button type="button" onClick={() => onChange(null)} className="flex items-center gap-1 rounded px-2 py-1 text-sm text-slate-600 hover:bg-slate-100"><X className="h-4 w-4" />Change</button>
            </div>
        );
    }
    if (adding) return <NewCar initial={query} disc={disc} makes={makes} onAdded={choose} onCancel={() => { setAdding(false); setDisc(null); }} />;

    return (
        <div>
            <div className="relative">
                <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-600" />
                <input value={query} onChange={(e) => setQuery(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') e.preventDefault(); }}
                    placeholder="Type the number plate or the owner's name" aria-label="Find a car" className={`${input} pl-9`} />
            </div>
            {can('workshop.vehicles.disc') && <DiscNote />}
            {wrong && <p role="alert" className="mt-1 text-sm text-red-700">{wrong}</p>}
            {results && (
                <ul className="mt-1 overflow-hidden rounded-lg border border-slate-200 bg-white">
                    {results.map((v) => (
                        <li key={v.id}>
                            <button type="button" onClick={() => choose(v)} className="w-full px-3 py-2.5 text-left text-sm hover:bg-orange-50">
                                <span className="font-semibold text-slate-800">{v.label}</span> <span className="text-slate-600">· {v.customer}</span>
                            </button>
                        </li>
                    ))}
                    {results.length === 0 && <li className="px-3 py-2.5 text-sm text-slate-600">This car is not on the system yet.</li>}
                </ul>
            )}
            {can('workshop.vehicles.store') && (
                <button type="button" onClick={() => setAdding(true)} className="mt-2 inline-flex items-center gap-1.5 rounded-lg px-2 py-1.5 text-sm font-semibold text-orange-700 hover:bg-orange-50">
                    <Plus className="h-4 w-4" />Add a new car
                </button>
            )}
        </div>
    );
}

function NewCar({ initial, disc, makes, onAdded, onCancel }) {
    const [car, setCar] = useState({ registration: /\d/.test(initial) ? initial.toUpperCase().trim() : '', make_id: '', model_id: '', year: '', ...disc });
    const [owner, setOwner] = useState(null);
    const [errors, setErrors] = useState({});
    const [saving, setSaving] = useState(false);
    const set = (k) => (e) => setCar((c) => ({ ...c, [k]: k === 'registration' ? e.target.value.toUpperCase() : e.target.value }));

    async function save() {
        setSaving(true); setErrors({});
        try {
            const res = await window.axios.post(route('workshop.vehicles.store'), {
                ...car, licence_expiry: car.licence_expiry || null, vin: car.vin || null, registration: car.registration.trim(), make_id: car.make_id || null, model_id: car.model_id || null, year: car.year || null, customer_id: owner.id,
            });
            onAdded(res.data.vehicle);
        } catch (e) {
            const list = e.response?.data?.errors ?? {};
            setErrors(Object.keys(list).length ? Object.fromEntries(Object.entries(list).map(([k, v]) => [k, v[0]])) : { registration: 'Could not save. Try again.' });
        } finally { setSaving(false); }
    }

    return (
        <div className="space-y-4 rounded-lg border border-slate-300 p-4" onKeyDown={(e) => { if (e.key === 'Enter' && e.target.tagName === 'INPUT') e.preventDefault(); }}>
            <p className="font-semibold text-slate-800">New car{disc && <span className="font-normal text-slate-700"> · from the disc: {disc.on_disc}</span>}</p>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <FormField label="Number plate" htmlFor="nc-reg" required error={errors.registration}><input id="nc-reg" autoFocus maxLength={20} value={car.registration} onChange={set('registration')} className={input} /></FormField>
                <CarFields data={car} set={(k, v) => setCar((c) => ({ ...c, [k]: v }))} errors={errors} makes={makes} />
                <FormField label="Year" htmlFor="nc-year" error={errors.year}><input id="nc-year" type="number" min="1950" value={car.year} onChange={set('year')} className={input} /></FormField>
            </div>
            <FormField label="Owner" required error={errors.customer_id}><CustomerSearch value={owner} onChange={setOwner} /></FormField>
            <div className="flex justify-end gap-2">
                <button type="button" onClick={onCancel} className="rounded-lg px-3 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100">Back</button>
                <button type="button" onClick={save} disabled={saving || !car.registration.trim() || !owner}
                    className="rounded-lg bg-orange-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-orange-800 disabled:opacity-40">{saving ? 'Saving…' : 'Save car'}</button>
            </div>
        </div>
    );
}
