import { useForm } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import CashMoves from '@/Components/CashMoves';
import CountForm from '@/Components/CountForm';
import ForeignMoney from '@/Components/ForeignMoney';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { BranchPick, Card, Field, crumbs, input, navConfig, primary } from '@/Components/MoneyPages';
import Select from '@/Components/Select';

export default function Takings({ branch, branches, till, float, suggest, banks, moves, foreign = [], tillId, drawers = null }) {
    const form = useForm({ branch_id: branch.id, amount: suggest > 0 ? String(suggest) : '', bank_id: banks[0]?.id, reference: '' });
    const { data, setData, errors } = form;
    const left = till - (Number(data.amount) || 0);
    return (
        <ModuleLayout navConfig={navConfig} title="Bank the takings" breadcrumbs={crumbs({ label: 'Bank the takings' })}>
            <div className="max-w-4xl space-y-5">
                <BranchPick branch={branch} branches={branches} to="finance.takings.index" />
                {drawers > 0 && <p role="status" className="rounded-lg border border-slate-300 bg-white p-4 text-base text-slate-800"><MoneyDisplay amount={drawers} className="font-semibold" /> of this is in the drawers of open shifts, and <MoneyDisplay amount={till - drawers} className="font-semibold" /> is not. Take to the bank only what is in the safe.</p>}
                <CountForm key={`count-${branch.id}-${till}`} branch={branch} to="finance.takings.count" title="1. Count the till" expected={till} say="The till should have" />
                <Card title="2. Take the rest to the bank">
                    <form onSubmit={(e) => { e.preventDefault(); form.post(route('finance.takings.store'), { preserveScroll: true, preserveState: false }); }} className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="How much goes to the bank?" error={errors.amount} hint={<>Then <MoneyDisplay amount={left} /> stays in the till. You wanted <MoneyDisplay amount={float} decimals={0} /> to stay.</>}><input type="number" min="0" step="0.01" value={data.amount} onChange={(e) => setData('amount', e.target.value)} className={input} /></Field>
                            <Field label="Number on the deposit slip" error={errors.reference}><input value={data.reference} maxLength={100} onChange={(e) => setData('reference', e.target.value)} className={input} /></Field>
                            {banks.length > 1 && <Field label="Which account?" error={errors.bank_id}><Select value={data.bank_id} onChange={(e) => setData('bank_id', Number(e.target.value))} className={input}>{banks.map((b) => <option key={b.id} value={b.id}>{b.label}</option>)}</Select></Field>}
                        </div>
                        <button type="submit" disabled={form.processing || !(Number(data.amount) > 0) || left < -0.004} className={primary}>Save</button>
                    </form>
                </Card>
                {foreign.length > 0 && <ForeignMoney key={`foreign-${branch.id}`} branch={branch} foreign={foreign} tillId={tillId} till={till} banks={banks} />}
                <CashMoves moves={moves} />
            </div>
        </ModuleLayout>
    );
}
