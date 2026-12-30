import { usePage } from '@inertiajs/react';
import FormField from '@/Components/FormField';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { fromWay } from '@/Components/Pos/paymentCore';
import Select from '@/Components/Select';

/**
 * How it is paid and how much, for money received and money paid out. With ZiG
 * the amount is typed in ZiG; `worth` says what it pays of the debt.
 */
export function usePayWith(form, owed) {
    const ways = usePage().props.payWays?.ways ?? [];
    const way = ways.find((w) => `way:${w.id}` === form.method) ?? null;
    const worthOf = (typed) => fromWay(Number(typed) || 0, way, owed);
    const send = () => (way ? { method: way.method, way: way.id, amount_fc: way.foreign ? Number(form.amount) : null } : {});
    return { ways, way, amount: worthOf(form.amount), worthOf, send };
}

export default function PayWith({ id, form, setMethod, setAmount, pay, methods, input }) {
    const { ways, way, amount } = pay;
    return (
        <>
            <FormField label="How is it paid?" htmlFor={`${id}-method`} required>
                <Select id={`${id}-method`} value={form.method} onChange={(e) => setMethod(e.target.value)} className={input}>
                    {methods.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                    {ways.map((w) => <option key={w.id} value={`way:${w.id}`} disabled={!!w.blocked}>{w.name}{w.blocked ? ` (${w.blocked})` : ''}</option>)}
                </Select>
            </FormField>
            <FormField label={way?.foreign ? `Amount in ${way.symbol}` : 'Amount'} htmlFor={`${id}-amt`} required>
                <input id={`${id}-amt`} type="number" step="0.01" min="0" value={form.amount} onChange={(e) => setAmount(e.target.value)} className={`${input} text-right tabular-nums`} />
                {way?.foreign && <p className="mt-1 text-sm text-slate-600">Worth <MoneyDisplay amount={amount} /> at {way.rate}{way.old ? `, the rate of ${way.date}` : ''}.</p>}
            </FormField>
        </>
    );
}
