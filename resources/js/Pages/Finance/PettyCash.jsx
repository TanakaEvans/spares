import { Link, useForm } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import CashMoves from '@/Components/CashMoves';
import CountForm from '@/Components/CountForm';
import EntityLink from '@/Components/EntityLink';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { BranchPick, Card, Field, crumbs, day, input, navConfig, primary } from '@/Components/MoneyPages';
import Select from '@/Components/Select';
import FindRows from '@/Components/FindRows';
import { useCan } from '@/lib/can';

export default function PettyCash({ branch, branches, balance, places, spent, moves }) {
    const { can } = useCan();
    const form = useForm({ branch_id: branch.id, amount: '', place_id: places[0]?.id });
    return (
        <ModuleLayout navConfig={navConfig} title="Petty cash" breadcrumbs={crumbs({ label: 'Petty cash' })}>
            <div className="max-w-4xl space-y-5">
                <div className="flex flex-wrap items-end gap-6"><p className="text-base text-slate-700">In the tin now<span className="block text-3xl font-bold text-slate-900"><MoneyDisplay amount={balance} /></span></p><BranchPick branch={branch} branches={branches} to="finance.petty-cash.index" />
                    {can('finance.expenses.create') && <Link href={route('finance.expenses.create')} className={`${primary} ml-auto`}>Record an expense</Link>}</div>
                <Card title="Put money in"><form onSubmit={(e) => { e.preventDefault(); form.post(route('finance.petty-cash.top-up'), { preserveScroll: true, onSuccess: () => form.reset('amount') }); }} className="flex flex-wrap items-end gap-4">
                    <Field label="How much?" error={form.errors.amount}><input type="number" min="0" step="0.01" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} className={input} /></Field>
                    <Field label="From" error={form.errors.place_id}><Select value={form.data.place_id} onChange={(e) => form.setData('place_id', Number(e.target.value))} className={input}>{places.map((p) => <option key={p.id} value={p.id}>{p.label}</option>)}</Select></Field>
                    <button type="submit" disabled={form.processing || !(Number(form.data.amount) > 0)} className={primary}>Save</button></form></Card>
                <CountForm key={`${branch.id}-${balance}`} branch={branch} to="finance.petty-cash.count" title="Count it" expected={balance} say="There should be" />
                {spent.length > 0 && <Card title="Spent lately"><FindRows><ul className="divide-y divide-slate-200">{spent.map((s) => <li key={s.id} className="flex items-center gap-4 py-2 text-base"><span className="min-w-0 flex-1"><EntityLink type="expense" id={s.id} label={s.kind} /><span className="block text-sm text-slate-600">{[day(s.date), s.payee].filter(Boolean).join(', ')}</span></span><MoneyDisplay amount={s.total} /></li>)}</ul></FindRows></Card>}
                <CashMoves moves={moves} />
            </div>
        </ModuleLayout>
    );
}
