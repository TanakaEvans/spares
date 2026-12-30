import { useForm } from '@inertiajs/react';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { Card, Field, input, quiet } from '@/Components/MoneyPages';

/** Count the notes and coins; the difference is shown before it is saved. */
export default function CountForm({ branch, to, title, expected, say, symbol, account }) {
    const form = useForm({ branch_id: branch.id, account_id: account ?? null, counted: '', note: '' });
    const { data, setData, errors } = form;
    const over = data.counted === '' ? null : Math.round((Number(data.counted) - expected) * 100) / 100;
    return (
        <Card title={title}>
            <form onSubmit={(e) => { e.preventDefault(); form.post(route(to), { preserveScroll: true, preserveState: false }); }} className="space-y-4">
                <p className="text-base text-slate-700">{say} <MoneyDisplay amount={expected} currency={symbol} className="font-semibold text-slate-900" />.</p>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="How much did you count?" error={errors.counted}><input type="number" min="0" step="0.01" value={data.counted} onChange={(e) => setData('counted', e.target.value)} className={input} /></Field>
                    {over !== null && over !== 0 && <Field label="Do you know why?" error={errors.note}><input value={data.note} maxLength={200} onChange={(e) => setData('note', e.target.value)} className={input} /></Field>}
                </div>
                {over !== null && <p role="status" className={`text-base font-medium ${over === 0 ? 'text-green-800' : 'text-red-700'}`}>{over === 0 ? 'Exactly right.' : <><MoneyDisplay amount={Math.abs(over)} currency={symbol} /> {over > 0 ? 'too much' : 'short'}. Count once more before you save.</>}</p>}
                <button type="submit" disabled={form.processing || data.counted === ''} className={quiet}>Save the count</button>
            </form>
        </Card>
    );
}
