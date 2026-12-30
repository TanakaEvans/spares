import { useState } from 'react';
import { router } from '@inertiajs/react';
import { ScanLine } from 'lucide-react';
import { Field, input } from '@/Components/Workshop/kit';
import { useCan } from '@/lib/can';
import { country } from '@/lib/local';

/** A 2D scanner types the barcode of a South African licence disc: many fields between % signs. */
export const isDisc = (text) => text.split('%').length > 9;
const here = () => country() === 'ZA';

/** @returns {{vehicle?: object, car?: object, error?: string}} the car we know, or what the disc says */
export async function readDisc(code) {
    try { return (await window.axios.post(route('workshop.vehicles.disc'), { code: code.trim() })).data; } catch (e) { return { error: e.response?.data?.message ?? 'Could not read the disc. Try again.' }; }
}

export const DiscNote = () => (here() ? <p className="mt-1 flex items-center gap-1.5 text-sm text-slate-700"><ScanLine className="h-4 w-4" />Or scan the licence disc.</p> : null);

/** On the page of a new car: scan first, and the fields fill in. */
export default function DiscField({ onCar }) {
    const { can } = useCan();
    const [code, setCode] = useState('');
    const [said, setSaid] = useState(null);
    if (!here() || !can('workshop.vehicles.disc')) return null;
    async function read() {
        if (!code.trim()) return;
        const found = await readDisc(code);
        setCode('');
        if (found.vehicle) { router.visit(route('workshop.vehicles.show', found.vehicle.id)); return; }
        if (found.car) { const { on_disc: name, ...car } = found.car; onCar(car); setSaid({ ok: `Filled in from the disc: ${name}.` }); } else setSaid({ error: found.error });
    }
    return (
        <div className="rounded-xl border border-slate-100 bg-white p-5">
            <Field label="Scan the licence disc (if you have a scanner)" error={said?.error}>
                <input value={code} autoComplete="off" onChange={(e) => setCode(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); read(); } }} onBlur={read} className={input} />
            </Field>
            {said?.ok && <p role="status" className="mt-1 text-sm text-green-800">{said.ok}</p>}
        </div>
    );
}
