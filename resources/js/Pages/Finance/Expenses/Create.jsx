import { useEffect, useMemo, useState } from 'react';
import { Link, useForm, usePage } from '@inertiajs/react';
import { BadgeCheck, Fuel, Home, Landmark, Megaphone, Pencil, Phone, Receipt, Shield, Sparkles, Truck, Umbrella, Users, Wrench, Zap } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import { DepartmentPick } from '@/Components/BooksParts';
import MoreFields from '@/Components/MoreFields';
import MoneyDisplay from '@/Components/MoneyDisplay';
import UnsavedChanges from '@/Components/UnsavedChanges';
import { Card, Field, Pills, crumbs, input, navConfig, primary, quiet } from '@/Components/MoneyPages';
import Select from '@/Components/Select';
import { useCan } from '@/lib/can';

const ICONS = { home: Home, users: Users, zap: Zap, fuel: Fuel, phone: Phone, wrench: Wrench, landmark: Landmark, pencil: Pencil, truck: Truck, shield: Shield, sparkles: Sparkles, badge: BadgeCheck, umbrella: Umbrella, megaphone: Megaphone };

export default function ExpenseCreate({ kinds, branches, places, banks, suppliers, departments, vatRate, approval, slipOver, start, repeating }) {
    const { can } = useCan();
    const { flash, currency } = usePage().props;
    const form = useForm({
        branch_id: '', department_id: null, gl_account_id: null, total: '', vat_amount: '', paid_from: 'till', paid_account_id: banks[0]?.id ?? null, supplier_id: null, payee: '', expense_date: '', due_date: '', reference: '', note: '', slip: null,
        repeating_bill_id: null, approver_username: '', approver_password: '', ...Object.fromEntries(Object.entries(start).filter(([, v]) => v !== null)),
    });
    const { data, setData, errors, processing } = form;
    const [vatByHand, setVatByHand] = useState(false);
    const kind = kinds.find((k) => k.id === data.gl_account_id);
    const supplier = useMemo(() => suppliers.find((s) => s.name.toLowerCase() === data.payee.trim().toLowerCase()), [suppliers, data.payee]);
    const total = Number(data.total) || 0;
    const vat = vatRate > 0 && kind?.vat && (!supplier || supplier.vat) ? Math.round((total * vatRate / (100 + vatRate)) * 100) / 100 : 0;
    useEffect(() => { if (!vatByHand) setData('vat_amount', vat); }, [vat, vatByHand]);
    const later = data.paid_from === 'later';
    const asks = approval.over !== null && total > approval.over && !approval.self;
    const needsSlip = slipOver !== null && total > slipOver && !data.slip;
    const vatNow = Number(data.vat_amount) || 0;

    // `ask`: nobody who may approve is here, so it waits for them.
    function save(e, ask = false) {
        e?.preventDefault();
        form.transform((d) => ({ ...d, ask, ...(ask ? { approver_username: '', approver_password: '' } : {}), supplier_id: supplier?.id ?? null, paid_account_id: d.paid_from === 'bank' ? d.paid_account_id : null, due_date: later ? d.due_date : null }));
        form.post(route('finance.expenses.store'), { forceFormData: true, preserveScroll: true, onSuccess: () => { form.reset(); setVatByHand(false); }, onError: () => setData('approver_password', '') });
    }

    return (
        <ModuleLayout navConfig={navConfig} title={repeating ? `Record: ${repeating.name}` : 'Record an expense'} breadcrumbs={crumbs(...(can('finance.expenses.index') ? [{ label: 'Expenses', href: route('finance.expenses.index') }] : []), { label: 'Record an expense' })}>
            <UnsavedChanges when={form.isDirty && !processing && total > 0} />
            <form onSubmit={save} className="max-w-3xl space-y-5">
                <Card title="What was it for?">
                    <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4" role="group" aria-label="What was it for?">
                        {kinds.map((k) => { const Icon = ICONS[k.icon] ?? Receipt; return (
                            <button key={k.id} type="button" aria-pressed={k.id === data.gl_account_id} onClick={() => setData('gl_account_id', k.id)}
                                className="flex min-h-14 items-center gap-2 rounded-lg border-2 border-slate-200 bg-white px-3 text-left text-base font-medium text-slate-800 hover:border-slate-400 aria-pressed:border-orange-700 aria-pressed:bg-orange-50"><Icon className="h-5 w-5 shrink-0 text-slate-600" />{k.label}</button>); })}
                    </div>
                    {errors.gl_account_id && <p role="alert" className="mt-2 text-base text-red-700">{errors.gl_account_id}</p>}
                    {can('purchasing.orders.create') && <p className="mt-3 text-sm text-slate-600">Parts to sell are not an expense. Order them under <Link href={route('purchasing.orders.create')} className="font-medium text-orange-800 underline">Buy</Link>.</p>}
                </Card>
                <Card>
                    <div className="space-y-5">
                        <Field label={`How much? (${currency?.symbol ?? ''}, everything together)`} error={errors.total}><input type="number" inputMode="decimal" min="0" step="0.01" value={data.total} onChange={(e) => setData('total', e.target.value)} className={`${input} max-w-xs text-xl font-semibold`} /></Field>
                        {vatNow > 0 && <p className="!mt-1 text-sm text-slate-600">VAT in it: <MoneyDisplay amount={vatNow} />. You need a tax invoice to claim it back. No tax invoice? <button type="button" className="font-medium text-orange-800 underline" onClick={() => { setVatByHand(true); setData('vat_amount', 0); }}>Take the VAT out</button></p>}
                        <div><p className="mb-1 text-base font-medium text-slate-800">Where did the money come from?</p>
                            <Pills label="Where did the money come from?" items={Object.entries(places)} value={data.paid_from} onPick={(k) => setData('paid_from', k)} />
                            {errors.paid_from && <p role="alert" className="mt-1 text-base text-red-700">{errors.paid_from}</p>}</div>
                        {data.paid_from === 'bank' && banks.length > 1 && <Field label="Which bank account?" error={errors.paid_account_id}><Select value={data.paid_account_id ?? ''} onChange={(e) => setData('paid_account_id', Number(e.target.value))} className={input}>{banks.map((b) => <option key={b.id} value={b.id}>{b.label}</option>)}</Select></Field>}
                        <Field label={later ? 'Who must be paid?' : 'Who was paid?'} error={errors.payee} hint={later && data.payee && !supplier ? 'A new name. It is added to your suppliers, so you can see what you owe.' : undefined}>
                            <input list="payees" value={data.payee} maxLength={150} onChange={(e) => setData('payee', e.target.value)} className={input} autoComplete="off" /></Field>
                        <datalist id="payees">{suppliers.map((s) => <option key={s.id} value={s.name} />)}</datalist>
                        <DepartmentPick departments={departments} branch={data.branch_id} value={data.department_id} onChange={(v) => setData('department_id', v)} error={errors.department_id} />
                        {later && <Field label="Pay before" error={errors.due_date}><input type="date" min={data.expense_date} value={data.due_date} onChange={(e) => setData('due_date', e.target.value)} className={input} /></Field>}
                        <Field label={needsSlip ? 'Photo of the slip (needed for this amount)' : 'Photo of the slip'} error={errors.slip}><input type="file" accept="image/jpeg,image/png,image/webp,application/pdf" onChange={(e) => setData('slip', e.target.files[0] ?? null)} className="block w-full text-base file:mr-3 file:min-h-11 file:rounded-lg file:border file:border-solid file:border-slate-300 file:bg-white file:px-4 file:text-base file:font-medium" /></Field>
                    </div>
                </Card>
                <MoreFields hint="Date, number, VAT, note" errors={errors} fields={['expense_date', 'reference', 'vat_amount', 'note', 'branch_id']}>
                    <Field label="Date" error={errors.expense_date}><input type="date" value={data.expense_date} onChange={(e) => setData('expense_date', e.target.value)} className={input} /></Field>
                    {branches.length > 1 && <Field label="Branch" error={errors.branch_id}><Select value={data.branch_id} onChange={(e) => setData({ ...data, branch_id: Number(e.target.value), department_id: null })} className={input}>{branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</Select></Field>}
                    <Field label="Number on the slip" error={errors.reference}><input value={data.reference} maxLength={100} onChange={(e) => setData('reference', e.target.value)} className={input} /></Field>
                    {vatRate > 0 && <Field label="VAT in the amount" error={errors.vat_amount} hint="Only what the tax invoice shows."><input type="number" min="0" step="0.01" value={data.vat_amount} onChange={(e) => { setVatByHand(true); setData('vat_amount', e.target.value); }} className={input} /></Field>}
                    <Field label="Note" error={errors.note}><textarea rows={2} value={data.note} onChange={(e) => setData('note', e.target.value)} className={`${input} py-2`} /></Field>
                </MoreFields>
                {asks && <Card title="Needs approval"><p className="mb-3 text-base text-slate-700">Above <MoneyDisplay amount={approval.over} decimals={0} /> somebody who may approve it must enter their own login.</p>
                    <div className="grid gap-4 sm:grid-cols-2"><Field label="Their username"><input value={data.approver_username} autoComplete="off" onChange={(e) => setData('approver_username', e.target.value)} className={input} /></Field>
                        <Field label="Their password"><input type="password" autoComplete="new-password" value={data.approver_password} onChange={(e) => setData('approver_password', e.target.value)} className={input} /></Field></div>
                    {errors.approver && <p role="alert" className="mt-2 text-base text-red-700">{errors.approver}</p>}
                    {!['till', 'petty'].includes(data.paid_from) && <p className="mt-4 flex flex-wrap items-center gap-3 text-base text-slate-700">Nobody here? <button type="button" disabled={processing || !kind || (later && !data.payee.trim())} onClick={() => save(null, true)} className={quiet}>Send it for approval</button> It is written in the books when they say yes.</p>}</Card>}
                {errors.expense && <p role="alert" className="rounded-lg bg-red-50 px-4 py-3 text-base text-red-800">{errors.expense}</p>}
                <div className="flex gap-3">
                    <button type="submit" disabled={processing || !kind || total <= 0 || (later && !data.payee.trim()) || (asks && !data.approver_password)} className={primary}>{processing ? 'Saving…' : 'Save expense'}</button>
                    {can('finance.expenses.index') && <Link href={route('finance.expenses.index')} className={quiet}>Cancel</Link>}
                </div>
                {flash?.success && !can('finance.expenses.show') && <p role="status" className="text-base text-green-800">{flash.success}</p>}
            </form>
        </ModuleLayout>
    );
}
