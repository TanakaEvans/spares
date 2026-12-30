import { useEffect, useState } from 'react';
import RecordDialog from '@/Components/RecordDialog';
import FormField from '@/Components/FormField';

const REASONS = [['out_of_stock', 'We sell it, but none are left'], ['not_stocked', 'We do not sell it'], ['too_expensive', 'Too expensive for the customer'], ['wrong_part', 'Not the right part']];

/** *We could not help*: one tap and it is written down, so the buyer knows what to stock. `ask` is {part} or {words, vehicle}. */
export default function LostSaleDialog({ ask, onClose, onSaved }) {
    const [data, setData] = useState({});
    const [state, setState] = useState(null);
    useEffect(() => { if (ask) { setData({ reason: ask.part ? 'out_of_stock' : 'not_stocked', qty: 1, search_text: ask.words ?? '', vehicle: ask.vehicle ?? '' }); setState(null); } }, [ask]);
    if (!ask) return null;

    async function save() {
        setState('busy');
        try {
            await window.axios.post(route('inventory.asked-for.store'), { ...data, part_id: ask.part?.id ?? null, search_text: ask.part ? null : data.search_text, vehicle: data.vehicle || null });
            onSaved();
        } catch (e) { setState(Object.values(e.response?.data?.errors ?? {})[0]?.[0] ?? 'Could not save. Try again.'); }
    }

    return (
        <RecordDialog open onClose={onClose} onSubmit={save} processing={state === 'busy'} title="We could not help" description="Write it down, so we know what to stock."
            submitDisabled={!ask.part && !data.search_text?.trim()}>
            {ask.part ? <p className="font-medium text-slate-900"><span className="font-mono">{ask.part.part_number}</span> {ask.part.description}</p>
                : <FormField label="What did they ask for?" htmlFor="ls-words" required><input id="ls-words" maxLength={150} value={data.search_text ?? ''} onChange={(e) => setData((d) => ({ ...d, search_text: e.target.value }))} /></FormField>}
            <fieldset className="space-y-2"><legend className="mb-1 font-medium text-slate-800">Why not?</legend>
                {REASONS.filter(([k]) => ask.part || k === 'not_stocked' || k === 'wrong_part').map(([k, text]) => (
                    <label key={k} className="flex min-h-9 items-center gap-3 text-slate-800"><input type="radio" name="ls-reason" checked={data.reason === k} onChange={() => setData((d) => ({ ...d, reason: k }))} />{text}</label>
                ))}
            </fieldset>
            <div className="grid grid-cols-2 gap-4">
                <FormField label="How many" htmlFor="ls-qty"><input id="ls-qty" type="number" min="0.01" step="any" value={data.qty ?? 1} onChange={(e) => setData((d) => ({ ...d, qty: e.target.value }))} /></FormField>
                <FormField label="Which car" htmlFor="ls-car"><input id="ls-car" maxLength={150} value={data.vehicle ?? ''} onChange={(e) => setData((d) => ({ ...d, vehicle: e.target.value }))} /></FormField>
            </div>
            {state && state !== 'busy' && <p role="alert" className="text-red-700">{state}</p>}
        </RecordDialog>
    );
}
