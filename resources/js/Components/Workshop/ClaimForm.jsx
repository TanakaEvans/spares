import { useEffect, useRef, useState } from 'react';
import { useForm } from '@inertiajs/react';
import { X } from 'lucide-react';
import { Card, Field, day, input, primary } from '@/Components/Workshop/kit';
import Select from '@/Components/Select';

/** Claim a failed part back: choose the part we fitted, and the job, supplier and what we paid fill in by themselves. */
export default function ClaimForm({ suppliers, start, find }) {
    const { data, setData, post, processing, reset, errors } = useForm({ job_card_part_id: '', supplier_id: '', fault: '', claim_amount: '' });
    const [part, setPart] = useState(null);
    const [words, setWords] = useState(find ?? '');
    const [found, setFound] = useState(null);
    const timer = useRef(null);

    function choose(p) {
        setPart(p); setFound(null); setWords('');
        setData((d) => ({ ...d, job_card_part_id: p.id, supplier_id: p.supplier_id ?? '', claim_amount: p.cost > 0 ? Number(p.cost).toFixed(2) : d.claim_amount }));
    }
    useEffect(() => { if (start) choose(start); }, [start?.id]);
    useEffect(() => {
        clearTimeout(timer.current);
        if (words.trim().length < 2) { setFound(null); return undefined; }
        timer.current = setTimeout(async () => { try { setFound((await window.axios.get(route('workshop.warranty.fitted', { q: words }))).data.fitted); } catch { /* keep the last list */ } }, 250);
        return () => clearTimeout(timer.current);
    }, [words]);

    return (
        <Card title="Claim a failed part" className="h-fit">
            <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); post(route('workshop.warranty.store'), { preserveScroll: true, onSuccess: () => { reset(); setPart(null); } }); }}>
                {part ? (
                    <div className="flex items-start justify-between gap-2 rounded-lg border border-slate-300 px-3 py-2 text-base text-slate-800">
                        <span><span className="font-mono font-semibold">{part.part_number}</span> {part.description}<span className="block text-slate-700">{part.job_number}{part.car && ` · ${part.car}`} · fitted {day(part.fitted_on)}{part.months > 0 && `, ${part.months} month${part.months === 1 ? '' : 's'} ago`}</span></span>
                        <button type="button" aria-label="Choose another part" onClick={() => { setPart(null); setData('job_card_part_id', ''); }} className="rounded p-1 hover:bg-slate-100"><X className="h-5 w-5" /></button>
                    </div>
                ) : (
                    <Field label="Which part failed?" error={errors.job_card_part_id} hint="Type the part, the job number or the number plate.">
                        <input value={words} onChange={(e) => setWords(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') e.preventDefault(); }} className={input} />
                    </Field>
                )}
                {found && (
                    <ul className="divide-y divide-slate-200 overflow-hidden rounded-lg border border-slate-300">
                        {found.map((p) => <li key={p.id}><button type="button" onClick={() => choose(p)} className="w-full px-3 py-2 text-left text-base text-slate-800 hover:bg-orange-50"><span className="font-mono font-semibold">{p.part_number}</span> {p.description}<span className="block text-sm text-slate-700">{p.job_number}{p.car && ` · ${p.car}`} · {day(p.fitted_on)}</span></button></li>)}
                        {found.length === 0 && <li className="px-3 py-2 text-base text-slate-700">We did not fit such a part on a job.</li>}
                    </ul>
                )}
                <Field label="Supplier" error={errors.supplier_id}>
                    <Select value={data.supplier_id} onChange={(e) => setData('supplier_id', e.target.value)} className={input}><option value="">Choose…</option>{suppliers.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</Select>
                </Field>
                <Field label="What went wrong?" error={errors.fault}><textarea rows={3} value={data.fault} onChange={(e) => setData('fault', e.target.value)} className={`${input} py-2`} /></Field>
                <Field label="How much do we claim?" error={errors.claim_amount}><input type="number" step="0.01" min="0" value={data.claim_amount} onChange={(e) => setData('claim_amount', e.target.value)} className={input} /></Field>
                <button type="submit" disabled={processing || !data.fault || data.claim_amount === ''} className={`${primary} w-full`}>{processing ? 'Saving…' : 'Save claim'}</button>
            </form>
        </Card>
    );
}
