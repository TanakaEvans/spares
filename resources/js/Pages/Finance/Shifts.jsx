import { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import MoneyDisplay from '@/Components/MoneyDisplay';
import DataTable from '@/Components/DataTable';
import RecordDialog from '@/Components/RecordDialog';
import EntityLink from '@/Components/EntityLink';
import StartShift, { CountFields, counted, emptyCount } from '@/Components/ShiftCount';
import { Card, crumbs, Field, input, navConfig, primary, quiet } from '@/Components/MoneyPages';
import Select from '@/Components/Select';
import FindRows from '@/Components/FindRows';
import { place } from '@/lib/local';

export const moment = (d) => (d ? new Date(d).toLocaleString(place(), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '—');

export function Over({ amount, symbol }) {
    if (amount === null || amount === undefined) return '—';
    if (amount === 0) return <span className="font-medium text-green-800">Right</span>;
    return <span className={`font-medium ${amount < 0 ? 'text-red-700' : 'text-amber-800'}`}><MoneyDisplay amount={Math.abs(amount)} currency={symbol} /> {amount < 0 ? 'short' : 'too much'}</span>;
}

/** Who has which drawer, and does the money agree. */
export default function Shifts({ branch, used, mine, open, done, people, tills, lastLeft, stays, all, safe, filters }) {
    const [ending, setEnding] = useState(null);
    const [dropping, setDropping] = useState(null);
    const own = tills[0].id;
    const of = (s, till = own) => s.counts.find((c) => c.till === till) ?? {};
    const look = (more) => router.get(route('finance.shifts.index'), { ...filters, ...more }, { preserveState: true, preserveScroll: true, replace: true });

    const Open = ({ s, me }) => (
        <div className="space-y-3">
            <p className="text-base text-slate-800">{me ? 'You started' : <><b className="font-semibold">{s.user}</b> started</>} at {moment(s.opened)} with <MoneyDisplay amount={of(s).opened} className="font-semibold" />.{of(s).safe > 0 && <> In the safe since then: <MoneyDisplay amount={of(s).safe} className="font-semibold" />.</>}{of(s).expected !== null && of(s).expected !== undefined && <> There should be <MoneyDisplay amount={of(s).expected} className="font-semibold" /> in the drawer now.</>}</p>
            {s.old && <p role="status" className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-base text-amber-950">This shift is open since an earlier day. Count the drawer and end it.</p>}
            <div className="flex flex-wrap gap-2">
                <button type="button" onClick={() => setEnding(s)} className={me ? primary : quiet}>{me ? 'End my shift' : 'End this shift'}</button>
                <button type="button" onClick={() => setDropping(s)} className={quiet}>Put money in the safe</button>
                <Link href={route('finance.shifts.show', s.id)} className={quiet}>Look inside</Link>
            </div>
        </div>
    );

    return (
        <ModuleLayout navConfig={navConfig} title="Cashier shifts" breadcrumbs={crumbs({ label: 'Cashier shifts' })}>
            <Head title="Cashier shifts" />
            <div className="space-y-5">
                {used && <Card title={mine ? 'Your shift is open' : 'Start your shift'} className="max-w-4xl">{mine ? <Open s={mine} me /> : <StartShift tills={tills} lastLeft={lastLeft} />}</Card>}
                {!used && <Card className="max-w-4xl"><p className="text-base text-slate-800">{branch.name} does not work with shifts. You can switch it on under What we do.</p></Card>}
                {open.length > 0 && <Card title={`Also open in ${branch.name}`} className="max-w-4xl"><ul className="divide-y divide-slate-200">{open.map((s) => <li key={s.id} className="py-4 first:pt-0 last:pb-0"><Open s={s} /></li>)}</ul></Card>}
                {safe !== null && <p className="text-base text-slate-700">Outside the open drawers there should be <MoneyDisplay amount={safe} className="font-semibold text-slate-900" />: in the safe, and what was left for the next one. <Link href={route('finance.takings.index')} className="font-medium text-orange-800 underline underline-offset-2">Bank the takings</Link></p>}

                <div className="flex flex-wrap items-end gap-3">
                    <Field label="From"><input type="date" value={filters.from} onChange={(e) => e.target.value && look({ from: e.target.value })} className={input} /></Field>
                    <Field label="Up to"><input type="date" value={filters.to} onChange={(e) => e.target.value && look({ to: e.target.value })} className={input} /></Field>
                    {filters.user_id && <button type="button" onClick={() => look({ user_id: undefined })} className={quiet}>Show everybody</button>}
                </div>

                {people.length > 0 && (
                    <Card title="Short and too much, per person">
                        <div className="overflow-x-auto"><FindRows><table className="w-full text-base">
                            <thead><tr className="border-b border-slate-300 text-left"><th className="py-2 pr-4">Person</th><th className="px-4 py-2 text-right">Shifts</th><th className="px-4 py-2 text-right">Not right</th><th className="px-4 py-2 text-right">Short</th><th className="px-4 py-2 text-right">Too much</th><th className="py-2 pl-4 text-right">Together</th></tr></thead>
                            <tbody className="divide-y divide-slate-200">{people.map((p) => <tr key={p.id}><td className="py-2 pr-4"><button type="button" onClick={() => look({ user_id: p.id })} className="min-h-11 text-left font-medium text-orange-800 underline underline-offset-2">{p.name}</button></td><td className="px-4 text-right tabular-nums">{p.shifts}</td><td className="px-4 text-right tabular-nums">{p.wrong}</td><td className="px-4 text-right"><MoneyDisplay amount={p.short} /></td><td className="px-4 text-right"><MoneyDisplay amount={p.over} /></td><td className="pl-4 text-right"><Over amount={p.net} /></td></tr>)}</tbody>
                        </table></FindRows></div>
                    </Card>
                )}

                <DataTable rows={done.data} pagination={done} emptyTitle="No ended shifts in this time" rowHref={(s) => route('finance.shifts.show', s.id)} columns={[
                    { key: 'opened', label: 'Started', render: (s) => <Link href={route('finance.shifts.show', s.id)} className="font-medium text-orange-800 underline underline-offset-2">{moment(s.opened)}</Link> },
                    { key: 'closed', label: 'Ended', render: (s) => moment(s.closed) },
                    ...(all ? [{ key: 'user', label: 'Person', render: (s) => <EntityLink type="user" id={s.user_id} label={s.user} /> }] : []),
                    { key: 'began', label: 'Began with', align: 'right', render: (s) => <MoneyDisplay amount={of(s).opened} /> },
                    { key: 'safe', label: 'To the safe', align: 'right', render: (s) => <MoneyDisplay amount={of(s).safe} /> },
                    { key: 'expected', label: 'Should be', align: 'right', render: (s) => <MoneyDisplay amount={of(s).expected} /> },
                    { key: 'counted', label: 'Counted', align: 'right', render: (s) => <MoneyDisplay amount={of(s).counted} /> },
                    { key: 'over', label: 'Difference', align: 'right', render: (s) => s.counts.filter((c) => c.till === own || c.over).map((c) => <div key={c.till}><Over amount={c.over} symbol={tills.find((t) => t.id === c.till)?.symbol} /></div>) },
                ]} />
            </div>
            {ending && <EndShift key={ending.id} shift={ending} tills={tills} stays={stays} onClose={() => setEnding(null)} />}
            {dropping && <Drop key={dropping.id} shift={dropping} tills={tills} onClose={() => setDropping(null)} />}
        </ModuleLayout>
    );
}

function EndShift({ shift, tills, stays, onClose }) {
    const form = useForm({ counted: emptyCount(tills), left: '', note: '' });
    const { data, setData, errors } = form;
    const own = data.counted[tills[0].id];
    const left = data.left === '' && own !== '' ? Math.min(Number(own), stays) : Number(data.left);
    form.transform((d) => ({ ...d, left }));
    return (
        <RecordDialog open onClose={onClose} title="End the shift" description="Count all the money in the drawer. Did you sell without internet? Send those sales first." submitLabel="End the shift" processing={form.processing} dirty={form.isDirty} submitDisabled={!counted(tills, data.counted)}
            onSubmit={() => form.post(route('finance.shifts.close', shift.id), { preserveScroll: true })}>
            <CountFields tills={tills} form={form} first />
            <Field label="How much stays in the drawer for the next one?" error={errors.left} hint={own !== '' && <>The rest, <MoneyDisplay amount={Math.max(0, Number(own) - left)} />, goes to the safe.</>}>
                <input type="number" inputMode="decimal" min="0" step="0.01" value={data.left} placeholder={own === '' ? '' : String(left)} onChange={(e) => setData('left', e.target.value)} className={input} />
            </Field>
            <Field label="Anything to say about it?" error={errors.note}><input value={data.note} maxLength={200} onChange={(e) => setData('note', e.target.value)} className={input} /></Field>
            {errors.shift && <p role="alert" className="text-base text-red-700">{errors.shift}</p>}
        </RecordDialog>
    );
}

function Drop({ shift, tills, onClose }) {
    const form = useForm({ account_id: tills[0].id, amount: '', note: '' });
    const { data, setData, errors } = form;
    return (
        <RecordDialog open onClose={onClose} title="Put money in the safe" processing={form.processing} dirty={form.isDirty} submitDisabled={!(Number(data.amount) > 0)}
            onSubmit={() => form.post(route('finance.shifts.drop', shift.id), { preserveScroll: true, onSuccess: onClose })}>
            {tills.length > 1 && <Field label="Which money?"><Select value={data.account_id} onChange={(e) => setData('account_id', Number(e.target.value))} className={input}>{tills.map((t) => <option key={t.id} value={t.id}>{t.label}</option>)}</Select></Field>}
            <Field label="How much?" error={errors.amount}><input type="number" inputMode="decimal" min="0" step="0.01" autoFocus value={data.amount} onChange={(e) => setData('amount', e.target.value)} className={input} /></Field>
            <Field label="Note" error={errors.note}><input value={data.note} maxLength={200} onChange={(e) => setData('note', e.target.value)} className={input} /></Field>
        </RecordDialog>
    );
}
