import { useForm, usePage } from '@inertiajs/react';
import CountForm from '@/Components/CountForm';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { Card, Field, input, primary } from '@/Components/MoneyPages';
import Select from '@/Components/Select';

/** Money of other currencies: count it, take it to the bank, or change it. */
export default function ForeignMoney({ branch, foreign, tillId, till, banks }) {
    const { currency } = usePage().props;
    const places = [
        ...foreign.map((p) => ({ id: p.id, label: p.label, symbol: p.symbol, currency: p.currency, amount: p.amount, till: p.till })),
        { id: tillId, label: 'Till', symbol: currency.symbol, currency: currency.code, amount: till, till: true },
        ...banks.map((b) => ({ id: b.id, label: b.label, symbol: currency.symbol, currency: currency.code, amount: null, till: false })),
    ];
    const form = useForm({ branch_id: branch.id, from_id: places[0].id, to_id: '', amount: '', got: '', reference: '' });
    const { data, setData, errors } = form;
    const [from, to] = [places.find((p) => p.id === Number(data.from_id)), places.find((p) => p.id === Number(data.to_id))];
    const changes = to && from.currency !== to.currency;
    const tooMuch = from.till && Number(data.amount) > from.amount + 0.004;
    return (
        <>
            {foreign.filter((p) => p.till).map((p) => <CountForm key={`${p.id}-${branch.id}-${p.amount}`} branch={branch} account={p.id} symbol={p.symbol} to="finance.takings.count" title={`Count the ${p.symbol} notes`} expected={p.amount} say="The till should have" />)}
            <Card title="Bank or change money of another currency">
                <ul className="mb-4 divide-y divide-slate-200">
                    {foreign.map((p) => <li key={p.id} className="flex justify-between py-2 text-base text-slate-800"><span>{p.label}</span><span className="text-right"><MoneyDisplay amount={p.amount} currency={p.symbol} className="font-semibold" /><span className="block text-sm text-slate-600">worth <MoneyDisplay amount={p.worth} /></span></span></li>)}
                </ul>
                <form onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, got: changes ? d.got : null })); form.post(route('finance.takings.move'), { preserveScroll: true, preserveState: (page) => Object.keys(page.props.errors).length > 0 }); }} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="From" error={errors.from_id}><Select value={data.from_id} onChange={(e) => setData('from_id', Number(e.target.value))} className={input}>{places.map((p) => <option key={p.id} value={p.id}>{p.label}</option>)}</Select></Field>
                        <Field label="To" error={errors.to_id}><Select value={data.to_id} onChange={(e) => setData('to_id', Number(e.target.value))} className={input}><option value="">Choose</option>{places.filter((p) => p.id !== from.id).map((p) => <option key={p.id} value={p.id}>{p.label}</option>)}</Select></Field>
                        <Field label={`How much ${from.symbol} leaves?`} error={errors.amount ?? (tooMuch ? 'That is more than there is.' : null)}><input type="number" min="0" step="0.01" value={data.amount} onChange={(e) => setData('amount', e.target.value)} className={input} /></Field>
                        {changes && <Field label={`How much ${to.symbol} did you get for it?`} error={errors.got}><input type="number" min="0" step="0.01" value={data.got} onChange={(e) => setData('got', e.target.value)} className={input} /></Field>}
                        <Field label="Number on the slip" error={errors.reference}><input value={data.reference} maxLength={100} onChange={(e) => setData('reference', e.target.value)} className={input} /></Field>
                    </div>
                    <button type="submit" disabled={form.processing || !to || !(Number(data.amount) > 0) || tooMuch || (changes && !(Number(data.got) > 0))} className={primary}>Save</button>
                </form>
            </Card>
        </>
    );
}
