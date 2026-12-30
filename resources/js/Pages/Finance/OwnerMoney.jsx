import { useForm } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import CashMoves from '@/Components/CashMoves';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { BranchPick, Card, Field, Pills, crumbs, input, navConfig, primary } from '@/Components/MoneyPages';
import Select from '@/Components/Select';

const WHAT = {
    owner_out: ['The owner took money out', 'For themselves, not for the business. It is not an expense, so profit stays right.', 'Taken from'],
    owner_in: ['The owner put money in', 'The business owes this back to the owner.', 'Put into'],
    owner_repaid: ['Pay the owner back', 'For money they put in, or paid from their own pocket.', 'Paid from'],
    opening: ['Money we already had', 'What was in the till or the bank before you started with this system. Do this once for each place.', 'It is in'],
};

export default function OwnerMoney({ branch, branches, places, taken, owed, moves }) {
    const form = useForm({ type: 'owner_out', branch_id: branch.id, amount: '', place_id: places[0]?.id, note: '' });
    const { data, setData, errors } = form;
    return (
        <ModuleLayout navConfig={navConfig} title="Owner's money" breadcrumbs={crumbs({ label: "Owner's money" })}>
            <div className="max-w-4xl space-y-5">
                <div className="flex flex-wrap items-end gap-x-8 gap-y-3">
                    <p className="text-base text-slate-700">Owner took out<span className="block text-3xl font-bold text-slate-900"><MoneyDisplay amount={taken} decimals={0} /></span></p>
                    <p className="text-base text-slate-700">Business owes the owner<span className="block text-3xl font-bold text-slate-900"><MoneyDisplay amount={owed} decimals={0} /></span></p>
                    <BranchPick branch={branch} branches={branches} to="finance.owner-money.index" />
                </div>
                <Card><form onSubmit={(e) => { e.preventDefault(); form.post(route('finance.owner-money.store'), { preserveScroll: true, onSuccess: () => form.reset('amount', 'note') }); }} className="space-y-4">
                    <Pills label="What happened?" items={Object.entries(WHAT).map(([k, v]) => [k, v[0]])} value={data.type} onPick={(k) => setData('type', k)} />
                    <p className="text-base text-slate-700">{WHAT[data.type][1]}</p>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field label="How much?" error={errors.amount}><input type="number" min="0" step="0.01" value={data.amount} onChange={(e) => setData('amount', e.target.value)} className={input} /></Field>
                        <Field label={WHAT[data.type][2]} error={errors.place_id}><Select value={data.place_id} onChange={(e) => setData('place_id', Number(e.target.value))} className={input}>{places.map((p) => <option key={p.id} value={p.id}>{p.label}</option>)}</Select></Field>
                        <Field label="Note" error={errors.note}><input value={data.note} maxLength={200} onChange={(e) => setData('note', e.target.value)} className={input} /></Field>
                    </div>
                    <button type="submit" disabled={form.processing || !(Number(data.amount) > 0)} className={primary}>Save</button>
                </form></Card>
                <CashMoves moves={moves} />
            </div>
        </ModuleLayout>
    );
}
