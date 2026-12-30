import { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import { Download } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import MoreFields from '@/Components/MoreFields';
import { Card, crumbs, Field, input, navConfig, Pills, primary, quiet } from '@/Components/MoneyPages';
import FindRows from '@/Components/FindRows';
import { useCan } from '@/lib/can';
import { daysAfter, today } from '@/lib/local';

/** First and last day of the month `back` months ago. */
function month(back) {
    const [y, m] = today().split('-').map(Number);
    const first = (n) => { const i = y * 12 + (m - 1) - back + n; return `${Math.floor(i / 12)}-${String((i % 12) + 1).padStart(2, '0')}-01`; };
    return { from: first(0), to: daysAfter(first(1), -1) };
}

/** Everything the accountant asks for at the end of the month. */
export default function Accountant({ layouts, accounts, files, year }) {
    const { can } = useCan();
    const [time, setTime] = useState(month(1));
    const [layout, setLayout] = useState('plain');
    const [each, setEach] = useState('day');
    const [slips, setSlips] = useState(false);
    const known = { last: month(1), before: month(2), now: month(0), ...(year ? { year } : {}) };
    const picked = Object.keys(known).find((k) => known[k].from === time.from && known[k].to === time.to) ?? '';
    const ok = time.from && time.to && time.from <= time.to;
    const get = (name, more = {}) => (ok ? route(`finance.accountant.download.${name}`, { ...time, ...more }) : undefined);
    const File = ({ to, children, look = quiet }) => <a href={to} aria-disabled={!to} className={`${look} ${to ? '' : 'pointer-events-none opacity-40'}`}><Download className="h-4 w-4" />{children}</a>;

    return (
        <ModuleLayout navConfig={navConfig} title="For the accountant" breadcrumbs={crumbs({ label: 'For the accountant' })}>
            <Head title="For the accountant" />
            {!files ? <Card><p className="text-base text-slate-800">These files show cost and profit, and your role may not see those. Ask the owner.</p></Card> : (
                <div className="max-w-4xl space-y-4">
                    <Card title="Which time?">
                        <Pills label="Which time" value={picked} onPick={(k) => setTime(known[k])} items={[['last', 'Last month'], ['before', 'The month before'], ['now', 'This month'], ...(year ? [['year', year.name]] : [])]} />
                        <div className="mt-3 grid max-w-md gap-4 sm:grid-cols-2">
                            <Field label="From"><input type="date" value={time.from} onChange={(e) => setTime({ ...time, from: e.target.value })} className={input} /></Field>
                            <Field label="Up to" error={!ok && 'This must be the later day.'}><input type="date" value={time.to} onChange={(e) => setTime({ ...time, to: e.target.value })} className={input} /></Field>
                        </div>
                    </Card>
                    <Card title="Month pack">
                        <p className="mb-3 text-base text-slate-700">One file with a PDF to read and all figures as sheets: profit and loss, balance sheet, trial balance, VAT, who owes us, whom we owe, and every entry.</p>
                        <File to={get('pack')} look={primary}>Month pack</File>
                    </Card>
                    <Card title="For their program">
                        <div className="space-y-4">
                            <Pills label="Program of the accountant" value={layout} onPick={setLayout} items={Object.entries(layouts)} />
                            {layout === 'xero' && <p className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-base text-amber-950">We could not check this layout with Xero itself. Let your accountant try one file first.</p>}
                            {['sage', 'pastel'].includes(layout) && <p className="text-base text-slate-700">Let your accountant try one file first. Every account must be in their program already.</p>}
                            <Pills label="How much detail" value={each} onPick={setEach} items={[['day', 'One entry a day'], ['entry', 'Every entry']]} />
                            <div className="flex flex-wrap gap-2">
                                <File to={get('journals', { layout, each })}>Journals</File>
                                <File to={get('people', { layout, who: 'customers' })}>Customers</File>
                                <File to={get('people', { layout, who: 'suppliers' })}>Suppliers</File>
                            </div>
                        </div>
                    </Card>
                    <Card title="Pack for the auditor">
                        <p className="mb-3 text-base text-slate-700">The month pack, and with it every line with its document and who wrote it, all documents, what was changed, who may do what, and the System check. Choose the whole year above.</p>
                        <label className="mb-3 flex min-h-11 items-center gap-3 text-base text-slate-800"><input type="checkbox" checked={slips} onChange={(e) => setSlips(e.target.checked)} className="h-5 w-5" />With the photos of slips (a large file)</label>
                        <File to={get('audit', slips ? { slips: 1 } : {})}>Pack for the auditor</File>
                    </Card>
                    {can('finance.accountant.codes') && <Codes accounts={accounts} />}
                    {can('auth.users.index') && <p className="text-base text-slate-700">Your accountant can also look for themselves: add them under <Link href={route('auth.users.index')} className="font-medium text-orange-800 underline underline-offset-2">People</Link> with the role <b className="font-semibold">Outside accountant</b>. They can change nothing.</p>}
                </div>
            )}
        </ModuleLayout>
    );
}

function Codes({ accounts }) {
    const form = useForm({ codes: Object.fromEntries(accounts.map((a) => [a.id, a.theirs ?? ''])) });
    const { data, setData, errors } = form;
    const filled = accounts.filter((a) => a.theirs).length;
    return (
        <MoreFields label={`Their account numbers${filled ? ` (${filled} filled in)` : ''}`}>
            <form onSubmit={(e) => { e.preventDefault(); form.put(route('finance.accountant.codes'), { preserveScroll: true }); }} className="space-y-4">
                <p className="text-base text-slate-700">Ask your accountant which number they use. Leave it empty when it is the same as ours.</p>
                <FindRows><ul className="divide-y divide-slate-200">
                    {accounts.map((a) => <li key={a.id}><label className="flex flex-wrap items-center gap-x-4 gap-y-1 py-2 text-base text-slate-900"><span className="w-14 tabular-nums text-slate-700">{a.code}</span><span className="min-w-40 flex-1">{a.name}</span>
                        <input value={data.codes[a.id]} maxLength={20} onChange={(e) => setData('codes', { ...data.codes, [a.id]: e.target.value })} aria-label={`Their number for ${a.name}`} className={`${input} max-w-48`} /></label>
                        {errors[`codes.${a.id}`] && <p role="alert" className="pb-2 text-base text-red-700">{errors[`codes.${a.id}`]}</p>}</li>)}
                </ul></FindRows>
                <button type="submit" disabled={form.processing || !form.isDirty} className={quiet}>{form.processing ? 'Saving…' : 'Save these numbers'}</button>
            </form>
        </MoreFields>
    );
}
