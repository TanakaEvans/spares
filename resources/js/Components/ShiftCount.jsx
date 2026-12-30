import MoneyDisplay from '@/Components/MoneyDisplay';
import { useForm } from '@inertiajs/react';
import { Field, input, primary } from '@/Components/MoneyPages';

export const emptyCount = (tills) => Object.fromEntries(tills.map((t) => [t.id, '']));
export const counted = (tills, values) => tills.every((t) => values[t.id] !== '');

/** One box for each kind of money in the drawer. */
export function CountFields({ tills, form, first = false }) {
    const { data, setData, errors } = form;
    return tills.map((t, i) => (
        <Field key={t.id} label={t.symbol ? `${t.label} (${t.symbol})` : 'How much did you count?'} error={errors[`counted.${t.id}`]}>
            <input type="number" inputMode="decimal" min="0" step="0.01" autoFocus={first && i === 0} value={data.counted[t.id]} onChange={(e) => setData('counted', { ...data.counted, [t.id]: e.target.value })} className={input} />
        </Field>
    ));
}

/** Before the first sale: count what is in the drawer. */
export default function StartShift({ tills, lastLeft }) {
    const form = useForm({ counted: emptyCount(tills) });
    const own = form.data.counted[tills[0].id];
    const differs = lastLeft !== null && own !== '' && Math.abs(Number(own) - lastLeft) > 0.004;
    return (
        <form onSubmit={(e) => { e.preventDefault(); form.post(route('finance.shifts.open'), { preserveScroll: true }); }} className="space-y-4">
            <p className="text-base text-slate-700">Count the money in the drawer before the first sale.{lastLeft !== null && <> The last one left <MoneyDisplay amount={lastLeft} className="font-semibold text-slate-900" />.</>}</p>
            <div className="grid max-w-2xl gap-4 sm:grid-cols-2"><CountFields tills={tills} form={form} first /></div>
            {differs && <p role="status" className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-base text-amber-950">That is not what was left. Count once more. If it stays so, start, and tell the manager.</p>}
            {form.errors.shift && <p role="alert" className="text-base text-red-700">{form.errors.shift}</p>}
            <button type="submit" disabled={form.processing || !counted(tills, form.data.counted)} className={primary}>{form.processing ? 'Starting…' : 'Start my shift'}</button>
        </form>
    );
}
