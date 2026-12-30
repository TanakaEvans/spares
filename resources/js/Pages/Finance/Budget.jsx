import { useEffect, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Copy, Plus, WandSparkles } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import MoneyDisplay from '@/Components/MoneyDisplay';
import RecordDialog from '@/Components/RecordDialog';
import UnsavedChanges from '@/Components/UnsavedChanges';
import { Card, Field, crumbs, input, navConfig, primary, quiet } from '@/Components/MoneyPages';
import Select from '@/Components/Select';
import FindRows from '@/Components/FindRows';
import { place } from '@/lib/local';

const short = (m) => new Date(`${m}T00:00:00`).toLocaleDateString(place(), { month: 'short' });
const number = (v) => Number(v) || 0;

function NewVersion({ year, copy, onClose }) {
    const form = useForm({ year_id: year.id, name: copy ? `${copy.name}, changed` : `Budget ${year.name}`, copy_id: copy?.id ?? null });
    return (
        <RecordDialog open onClose={onClose} title={copy ? 'New version of the budget' : 'Make a budget'} processing={form.processing} submitDisabled={!form.data.name} onSubmit={() => form.post(route('finance.budgets.store'), { onSuccess: onClose })}>
            <Field label="Name" error={form.errors.name}><input autoFocus value={form.data.name} maxLength={80} onChange={(e) => form.setData('name', e.target.value)} className={input} /></Field>
            {copy && <p className="text-base text-slate-700">All amounts are copied. The old version stays, and reports use the new one.</p>}
        </RecordDialog>
    );
}

function FillIn({ budget, branch, onClose }) {
    const form = useForm({ percent: 0, branch_id: branch });
    return (
        <RecordDialog open onClose={onClose} title="Fill in from last year" submitLabel="Fill in" processing={form.processing} onSubmit={() => form.post(route('finance.budgets.fill', budget.id), { preserveScroll: true, onSuccess: onClose })}>
            <p className="text-base text-slate-700">Every month gets the real figure of the same month last year. What is there already is replaced.</p>
            <Field label="Higher or lower by (%)" error={form.errors.percent} hint="10 = ten percent more. -5 = five percent less."><input type="number" step="0.5" value={form.data.percent} onChange={(e) => form.setData('percent', e.target.value)} className={`${input} max-w-40`} /></Field>
        </RecordDialog>
    );
}

export default function Budget({ years, year, versions, budget, months, amounts, accounts, branches, branch }) {
    const [mine, setMine] = useState(amounts);
    const [changed, setChanged] = useState({});
    const [saving, setSaving] = useState(false);
    const [open, setOpen] = useState(null);
    useEffect(() => { setMine(amounts); setChanged({}); }, [amounts]);
    const look = (more) => router.get(route('finance.budgets.index'), { year: year?.id, budget: budget?.id, branch, ...more }, { preserveScroll: true });
    const dirty = Object.keys(changed).length > 0;
    const put = (account, values) => { setMine((m) => ({ ...m, [account]: { ...m[account], ...values } })); setChanged((c) => ({ ...c, [account]: { ...c[account], ...values } })); };
    const save = () => { setSaving(true); router.put(route('finance.budgets.update', budget.id), { branch_id: branch, amounts: changed }, { preserveScroll: true, onFinish: () => setSaving(false) }); };
    const row = (id) => months.reduce((n, m) => n + number(mine[id]?.[m]), 0);
    const column = (type, m) => accounts.filter((a) => a.type === type).reduce((n, a) => n + number(mine[a.id]?.[m]), 0);
    const part = (type, title) => (<>
        <tr className="bg-slate-50"><th colSpan={months.length + 2} className="sticky left-0 px-3 py-2 text-left font-semibold text-slate-900">{title}</th></tr>
        {accounts.filter((a) => a.type === type).map((a) => <tr key={a.id}>
            <th scope="row" className="sticky left-0 min-w-44 bg-white px-3 py-1 text-left font-normal">{a.name}</th>
            {months.map((m, i) => <td key={m} className="px-1 py-1"><input type="number" step="1" disabled={!budget.in_use} value={mine[a.id]?.[m] ?? ''} aria-label={`${a.name}, ${short(m)}`} onChange={(e) => put(a.id, { [m]: e.target.value })}
                onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); put(a.id, Object.fromEntries(months.slice(i).map((x) => [x, mine[a.id]?.[m] ?? '']))); } }} className={`${input} min-w-24 px-2 text-right tabular-nums`} /></td>)}
            <td className="px-3 py-1 text-right font-semibold tabular-nums"><MoneyDisplay amount={row(a.id)} decimals={0} /></td></tr>)}
        <tr className="border-t-2 border-slate-300 font-bold text-slate-900"><th className="sticky left-0 bg-white px-3 py-2 text-left">{title} together</th>{months.map((m) => <td key={m} className="px-3 py-2 text-right tabular-nums"><MoneyDisplay amount={column(type, m)} decimals={0} /></td>)}
            <td className="px-3 py-2 text-right tabular-nums"><MoneyDisplay amount={months.reduce((n, m) => n + column(type, m), 0)} decimals={0} /></td></tr>
    </>);
    return (
        <ModuleLayout navConfig={navConfig} title="Budget" breadcrumbs={crumbs({ label: 'Budget' })}>
            <UnsavedChanges when={dirty && !saving} />
            <div className="space-y-5">
                <div className="flex flex-wrap items-end gap-4">
                    <Field label="Year"><Select value={year?.id ?? ''} onChange={(e) => look({ year: e.target.value, budget: undefined })} className={input}>{years.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}</Select></Field>
                    {versions.length > 1 && <Field label="Version"><Select value={budget?.id ?? ''} onChange={(e) => look({ budget: e.target.value })} className={input}>{versions.map((v) => <option key={v.id} value={v.id}>{v.name}{v.in_use ? ' (in use)' : ''}</option>)}</Select></Field>}
                    {budget && branches.length > 1 && <Field label="For"><Select value={branch ?? ''} onChange={(e) => look({ branch: e.target.value || undefined })} className={input}><option value="">The whole business</option>{branches.map((b) => <option key={b.id} value={b.id}>{b.name} only</option>)}</Select></Field>}
                    {budget?.in_use && <button type="button" onClick={save} disabled={!dirty || saving} className={primary}>{saving ? 'Saving…' : 'Save the budget'}</button>}
                    {budget?.in_use && <button type="button" onClick={() => setOpen('fill')} disabled={dirty} className={quiet}><WandSparkles className="h-5 w-5" />Fill in from last year</button>}
                    {budget && <button type="button" onClick={() => setOpen('copy')} disabled={dirty} className={quiet}><Copy className="h-5 w-5" />New version</button>}
                </div>
                {!year ? <Card><p className="text-base text-slate-700">There is no financial year yet.</p></Card> : !budget ? <Card title={`No budget for ${year.name} yet`}>
                    <p className="mb-3 text-base text-slate-700">Write what you plan to earn and spend in each month. Then you see every day whether you are on track.</p><button type="button" onClick={() => setOpen('new')} className={primary}><Plus className="h-5 w-5" />Make a budget</button></Card> : (<>
                    <p className="text-base text-slate-700">{budget.in_use ? <>Press <kbd className="rounded border border-slate-300 bg-slate-50 px-1.5">Enter</kbd> in an amount to use it for all months after it too.</> : 'This is an old version. It can only be looked at.'}{branches.length > 1 && ' What you plan for the whole business and what you plan for one branch are added together.'}</p>
                    <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white"><FindRows pages={false}><table className="text-base text-slate-800">
                        <thead><tr className="border-b border-slate-300 text-slate-900"><th className="sticky left-0 bg-white px-3 py-3" />{months.map((m) => <th key={m} className="px-3 py-3 text-right font-semibold">{short(m)}</th>)}<th className="px-3 py-3 text-right font-semibold">Year</th></tr></thead>
                        <tbody className="divide-y divide-slate-100">{part('revenue', 'Income')}{part('expense', 'Costs')}</tbody></table></FindRows></div></>)}
            </div>
            {(open === 'new' || open === 'copy') && <NewVersion year={year} copy={open === 'copy' ? budget : null} onClose={() => setOpen(null)} />}
            {open === 'fill' && <FillIn budget={budget} branch={branch} onClose={() => setOpen(null)} />}
        </ModuleLayout>
    );
}
