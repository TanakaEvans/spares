import { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import MoneyDisplay from '@/Components/MoneyDisplay';
import RecordDialog from '@/Components/RecordDialog';
import { CountFields, counted } from '@/Components/ShiftCount';
import { Card, crumbs, Field, input, navConfig, quiet } from '@/Components/MoneyPages';
import { moment, Over } from '@/Pages/Finance/Shifts';
import { useCan } from '@/lib/can';

/** One shift: how it was counted and every entry in it. */
export default function Shift({ shift, tills, drops, entries, corrections }) {
    const { can } = useCan();
    const [open, setOpen] = useState(false);
    const symbol = (till) => tills.find((t) => t.id === till)?.symbol;
    const rows = shift.counts.filter((c, i) => i === 0 || c.opened || c.counted || c.expected || c.over);
    const lines = [...(entries ?? []), ...drops.map((d) => ({ id: `d${d.id}`, at: d.at, what: `Put in the safe${d.note ? `: ${d.note}` : ''}`, till: d.till, amount: -d.amount }))].sort((a, b) => (a.at < b.at ? -1 : 1));
    return (
        <ModuleLayout navConfig={navConfig} title={`Shift of ${shift.user}`} breadcrumbs={crumbs({ label: 'Cashier shifts', href: route('finance.shifts.index') }, { label: moment(shift.opened) })}>
            <Head title={`Shift of ${shift.user}`} />
            <div className="max-w-4xl space-y-5">
                <Card>
                    <p className="text-base text-slate-800">{shift.branch}. Started {moment(shift.opened)}{shift.closed ? `, ended ${moment(shift.closed)}${shift.closed_by ? ` by ${shift.closed_by}` : ''}` : ', still open'}.{shift.left !== null && <> <MoneyDisplay amount={shift.left} /> stayed in the drawer.</>}</p>
                    {shift.note && <p className="mt-1 text-base text-slate-800">“{shift.note}”</p>}
                    <div className="mt-4 overflow-x-auto"><table className="w-full text-base">
                        <thead><tr className="border-b border-slate-300 text-left"><th className="py-2 pr-4">Money</th><th className="px-4 py-2 text-right">Began with</th><th className="px-4 py-2 text-right">To the safe</th><th className="px-4 py-2 text-right">Should be</th><th className="px-4 py-2 text-right">Counted</th><th className="py-2 pl-4 text-right">Difference</th></tr></thead>
                        <tbody className="divide-y divide-slate-200">{rows.map((c) => <tr key={c.till}><td className="py-3 pr-4">{tills.find((t) => t.id === c.till)?.label}</td>{[c.opened, c.safe, c.expected, c.counted].map((v, i) => <td key={i} className="px-4 text-right">{v === null ? '—' : <MoneyDisplay amount={v} currency={symbol(c.till)} />}</td>)}<td className="pl-4 text-right"><Over amount={c.over} symbol={symbol(c.till)} /></td></tr>)}</tbody>
                    </table></div>
                    {corrections && can('finance.shifts.correct') && <button type="button" onClick={() => setOpen(true)} className={`${quiet} mt-4`}>The count was written down wrong</button>}
                </Card>
                <Card title="What happened in it">
                    {entries === null && <p className="mb-3 text-base text-slate-700">You see the entries after you have counted the drawer.</p>}
                    {lines.length === 0 && entries !== null && <p className="text-base text-slate-700">No cash came in or went out.</p>}
                    <ul className="divide-y divide-slate-200">{lines.map((l) => (
                        <li key={l.id} className="flex flex-wrap items-baseline gap-x-4 py-3 text-base text-slate-900"><span className="w-32 text-slate-700">{moment(l.at)}</span>
                            <span className="min-w-48 flex-1">{l.journal && can('finance.journals.show') ? <Link href={route('finance.journals.show', l.journal)} className="underline underline-offset-2">{l.what}</Link> : l.what}{l.late && <span className="block text-amber-800">Came in after the shift was ended.</span>}</span>
                            <MoneyDisplay amount={l.amount} currency={symbol(l.till)} className="font-medium" /></li>
                    ))}</ul>
                </Card>
            </div>
            {open && <Correct shift={shift} tills={tills} onClose={() => setOpen(false)} />}
        </ModuleLayout>
    );
}

function Correct({ shift, tills, onClose }) {
    const form = useForm({ counted: Object.fromEntries(tills.map((t) => [t.id, String(shift.counts.find((c) => c.till === t.id)?.counted ?? 0)])), why: '' });
    return (
        <RecordDialog open onClose={onClose} title="Correct the count" description="Only the change goes to the books. We keep who changed it and why." processing={form.processing} dirty={form.isDirty} submitDisabled={!counted(tills, form.data.counted) || !form.data.why.trim()}
            onSubmit={() => form.put(route('finance.shifts.correct', shift.id), { preserveScroll: true, onSuccess: onClose })}>
            <CountFields tills={tills} form={form} first />
            <Field label="Why?" error={form.errors.why}><input value={form.data.why} maxLength={200} onChange={(e) => form.setData('why', e.target.value)} className={input} /></Field>
        </RecordDialog>
    );
}
