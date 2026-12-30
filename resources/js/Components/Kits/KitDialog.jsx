import { useEffect, useRef, useState } from 'react';
import { Loader2 } from 'lucide-react';
import RecordDialog from '@/Components/RecordDialog';
import MoneyDisplay from '@/Components/MoneyDisplay';
import FormField from '@/Components/FormField';
import PartPicker from '@/Components/Sales/PartPicker';
import { fmt, qtyFmt } from '@/Components/Pos/posMath';
import Select from '@/Components/Select';
import { workOut } from './kits';

/** Choose the level, the oil and the changes of one kit before it goes on a sale, a quote or a job. */
export default function KitDialog({ kit, customerId, branchId, vatRate, withLabour = false, processing = false, submitLabel = 'Add kit', onClose, onDone }) {
    const [state, setState] = useState(null);
    const [work, setWork] = useState(null);
    const [levels, setLevels] = useState([]);
    const [swapping, setSwapping] = useState(null);
    const [loading, setLoading] = useState(false);
    const [failed, setFailed] = useState(false);
    const turn = useRef(0);

    useEffect(() => {
        setState(kit ? { kit_id: kit.kit_id, level: kit.level ?? 'good', qty: kit.qty ?? 1, picks: kit.picks ?? {} } : null);
        setWork(null); setSwapping(null); setFailed(false);
    }, [kit]);

    useEffect(() => {
        if (!state) return undefined;
        const mine = ++turn.current; // an older answer never replaces a newer one
        setLoading(true);
        const timer = setTimeout(async () => {
            try {
                const data = await workOut(state, customerId, branchId);
                if (mine === turn.current) { setWork(data.kit); setLevels(data.levels); setFailed(false); }
            } catch { if (mine === turn.current) setFailed(true); } finally { if (mine === turn.current) setLoading(false); }
        }, 150);
        return () => clearTimeout(timer);
    }, [state]);

    if (!kit || !state) return null;
    const pick = (line, value) => setState((s) => ({ ...s, picks: { ...s.picks, [line]: value } }));

    return (
        <RecordDialog open onClose={onClose} title={work?.name ?? kit.name ?? 'Kit'} size="lg" submitLabel={submitLabel} processing={processing}
            submitDisabled={loading || failed || !work || !!work.problem} onSubmit={() => onDone({ ...state, qty: Number(state.qty) || 1, work })}>
            {!work ? <p className="flex items-center gap-2 text-slate-700">{failed ? 'Could not read this kit. Close this and try again.' : <><Loader2 className="h-5 w-5 animate-spin" />Working it out…</>}</p> : (
                <div className="max-h-[60vh] space-y-4 overflow-y-auto pr-1">
                    {levels.length > 0 && (
                        <div className="grid gap-2 sm:grid-cols-3" role="group" aria-label="Which one">
                            {levels.map((l) => (
                                <button key={l.level} type="button" aria-pressed={work.level === l.level} onClick={() => setState((s) => ({ ...s, level: l.level }))}
                                    className="rounded-xl border-2 border-slate-300 bg-white p-3 text-left aria-pressed:border-orange-700 aria-pressed:bg-orange-50">
                                    <span className="block font-semibold text-slate-900">{l.label}</span>
                                    <span className="block tabular-nums text-slate-800"><MoneyDisplay amount={l.incl} /></span>
                                    {l.can_make !== null && <span className={`block text-sm ${l.can_make > 0 ? 'text-slate-600' : 'text-red-700'}`}>{l.can_make > 0 ? `Enough for ${l.can_make}` : 'Not enough stock'}</span>}
                                </button>
                            ))}
                        </div>
                    )}
                    <div className="w-32">
                        <FormField label="How many kits" htmlFor="kit-qty"><input id="kit-qty" type="number" min="1" step="1" value={state.qty} onChange={(e) => setState((s) => ({ ...s, qty: e.target.value }))} /></FormField>
                    </div>
                    <ul className="divide-y divide-slate-200 rounded-xl border border-slate-200">
                        {work.lines.map((l) => {
                            const short = !l.off && l.part_id && l.available < l.qty;
                            return (
                                <li key={l.line_id} className={`space-y-2 px-3 py-2.5 ${l.off ? 'bg-slate-50' : ''}`}>
                                    <div className="flex items-start gap-3">
                                        <div className="min-w-0 flex-1">
                                            <p className={`font-medium text-slate-900 ${l.off ? 'line-through' : ''}`}>{qtyFmt(l.qty)} × {l.description}</p>
                                            <p className="text-sm text-slate-600">
                                                {l.part_number && <span className="font-mono">{l.part_number}</span>}
                                                {l.part_id && !l.off && <span className={short ? 'text-red-700' : ''}> · {fmt(l.available).replace(/[.,]00$/, '')} in stock</span>}
                                                {l.swapped && ' · changed'}
                                            </p>
                                        </div>
                                        {!l.off && l.part_id && <span className="tabular-nums text-slate-900">{fmt(l.excl + l.vat)}</span>}
                                    </div>
                                    {l.type === 'choose' && !l.off && (
                                        <Select value={l.part_id ?? ''} aria-label={`Choose the ${l.name}`} onChange={(e) => pick(l.line_id, { part_id: Number(e.target.value) || null })}>
                                            <option value="">Choose the {l.name}…</option>
                                            {l.choices.map((c) => <option key={c.id} value={c.id}>{c.description} ({c.part_number}) · {fmt(c.available).replace(/[.,]00$/, '')} in stock</option>)}
                                        </Select>
                                    )}
                                    {swapping === l.line_id && <PartPicker autoFocus customerId={customerId} vatRate={vatRate} placeholder="Find the part to use instead" onPick={(p) => { pick(l.line_id, { part_id: p.id }); setSwapping(null); }} />}
                                    <div className="flex gap-4 text-sm">
                                        {l.may_swap && !l.off && <button type="button" onClick={() => setSwapping(swapping === l.line_id ? null : l.line_id)} className="py-1 font-medium text-orange-800 underline underline-offset-2">Use another part</button>}
                                        {l.swapped && <button type="button" onClick={() => pick(l.line_id, {})} className="py-1 font-medium text-orange-800 underline underline-offset-2">Back to the usual part</button>}
                                        <button type="button" onClick={() => pick(l.line_id, l.off ? {} : { off: true })} className="py-1 font-medium text-orange-800 underline underline-offset-2">{l.off ? 'Put it back' : 'Leave it out'}</button>
                                    </div>
                                </li>
                            );
                        })}
                        {withLabour && work.labour.map((l) => <li key={l.line_id} className="px-3 py-2.5 text-slate-800">{qtyFmt(l.hours)} hours · {l.description} <span className="text-sm text-slate-600">(charged on top)</span></li>)}
                    </ul>
                    {work.notes.map((n) => <p key={n} className="text-sm text-slate-700">{n}</p>)}
                    {!withLabour && work.labour.length > 0 && <p className="text-sm text-slate-700">Labour is not added here. Open a job card to charge it.</p>}
                    {!work.whole && work.normal_incl > 0 && <p className="text-sm text-slate-700">Something is left out, so each part sells at its own price.</p>}
                    {work.problem && <p role="alert" className="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-amber-900">{work.problem}</p>}
                    <div className="flex items-baseline justify-between border-t border-slate-200 pt-3">
                        <span className="text-slate-700">{work.normal_incl - work.incl > 0.004 ? <>Apart: <MoneyDisplay amount={work.normal_incl} /></> : ''}{work.deposit > 0 && !withLabour ? <> Plus <MoneyDisplay amount={work.deposit} /> held for the old units</> : ''}</span>
                        <span className="text-xl font-bold tabular-nums text-slate-900"><MoneyDisplay amount={work.incl} /></span>
                    </div>
                </div>
            )}
        </RecordDialog>
    );
}
