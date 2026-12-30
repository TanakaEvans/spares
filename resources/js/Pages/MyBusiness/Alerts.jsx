import { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { BellRing, Check, SlidersHorizontal } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import EmptyState from '@/Components/EmptyState';
import Pagination from '@/Components/Pagination';
import RecordDialog from '@/Components/RecordDialog';
import { Pills } from '@/Components/MoneyPages';
import { card, crumbs, input, navConfig, quiet, useErrors } from '@/Components/MyBusiness';
import { useCan } from '@/lib/can';
import { place } from '@/lib/local';

const when = (at) => new Date(at).toLocaleString(place(), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
const keep = { preserveScroll: true };

/** Unusual things that happened, the newest first. */
export default function Alerts({ alerts, counts, kinds, filters, rules }) {
    const { can } = useCan();
    const [choosing, setChoosing] = useState(false);
    const total = Object.values(counts).reduce((a, b) => a + Number(b), 0);
    const look = (more) => router.get(route('my-business.alerts.index'), Object.fromEntries(Object.entries({ ...filters, ...more }).filter(([, v]) => v)), { ...keep, preserveState: true, replace: true });
    const may = can('my-business.alerts.seen');
    const newest = Math.max(0, ...alerts.data.map((a) => a.id));
    return (
        <ModuleLayout navConfig={navConfig} title="Alerts" breadcrumbs={crumbs({ label: 'Alerts' })}
            actions={<div className="flex flex-wrap gap-2">
                {may && !filters.show && alerts.data.length > 1 && !filters.kind && <button type="button" className={quiet} onClick={() => router.post(route('my-business.alerts.seen-all'), { until: newest }, keep)}><Check className="h-4 w-4" />I have seen them all</button>}
                {rules && <button type="button" className={quiet} onClick={() => setChoosing(true)}><SlidersHorizontal className="h-4 w-4" />What to tell me</button>}
            </div>}>
            <Head title="Alerts" />
            <div className="max-w-4xl space-y-4">
                <Pills label="Seen or not" value={filters.show ?? ''} onPick={(show) => look({ show })} items={[['', `To look at (${total})`], ['all', 'All']]} />
                <Pills label="About" value={filters.kind ?? ''} onPick={(kind) => look({ kind })} items={[['', 'Everything'], ...Object.entries(kinds).map(([k, name]) => [k, counts[k] ? `${name} (${counts[k]})` : name])]} />
                {alerts.data.length === 0 ? <EmptyState icon={BellRing} title="Nothing unusual" message="When something unusual happens, you read it here." /> : (
                    <ul className="space-y-2">
                        {alerts.data.map((a) => (
                            <li key={a.id} className={`${card} flex flex-wrap items-start justify-between gap-3`}>
                                <div className="min-w-0 basis-full sm:basis-0 sm:flex-1">
                                    <p className="text-base font-semibold text-slate-900">{a.kind}{a.times > 1 && <span className="font-normal text-slate-700"> · {a.times} times today</span>}</p>
                                    <p className="text-base text-slate-900">{a.message}</p>
                                    <p className="text-sm text-slate-700">{[when(a.at), a.by, a.branch].filter(Boolean).join(' · ')}{a.seen && ` · seen by ${a.seen.by ?? 'somebody'}, ${when(a.seen.at)}`}</p>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    {a.url && <Link href={a.url} className={quiet}>Open</Link>}
                                    {may && !a.seen && <button type="button" className={quiet} onClick={() => router.post(route('my-business.alerts.seen', a.id), {}, keep)}><Check className="h-4 w-4" />Seen</button>}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination data={alerts} />
            </div>
            {choosing && <Rules rules={rules} onClose={() => setChoosing(false)} />}
        </ModuleLayout>
    );
}

const SAY = {
    margin: (v) => <>A part was sold and we earned less than {v(0)}% of its price. (0: only below cost.)</>,
    refund: (v) => <>More than {v(0)} was given back in cash.</>,
    correction: (v) => <>Stock was corrected by more than {v(0)}</>,
    price: (v) => <>Somebody changed a selling price by more than {v(0)}%</>,
    short: (v) => <>A drawer or petty cash was more than {v(0)} short.</>,
    credit: () => <>Somebody raised the credit limit of a customer.</>,
    login: (v) => <>Somebody signed in before {v(0, 'time')} or after {v(1, "time")}</>,
};

function Rules({ rules, onClose }) {
    const errors = useErrors();
    const form = useForm({ email: rules.email, kinds: rules.kinds });
    const { data, setData } = form;
    const change = (kind, more) => setData('kinds', { ...data.kinds, [kind]: { ...data.kinds[kind], ...more } });
    const failed = Object.values(errors);
    return (
        <RecordDialog open onClose={onClose} title="Tell me when" description="This stops nothing. It only tells you." processing={form.processing} dirty={form.isDirty}
            onSubmit={() => form.put(route('my-business.alerts.rules'), { ...keep, onSuccess: onClose })}>
            <ul className="divide-y divide-slate-200">
                {Object.keys(SAY).map((kind) => {
                    const k = data.kinds[kind];
                    const field = (i, type = 'number') => <input type={type} min={type === 'number' ? 0 : undefined} step={type === 'number' ? 'any' : undefined} aria-label={`${kind} ${i + 1}`} disabled={!k.on} value={k.values[i] ?? ''} onChange={(e) => change(kind, { values: k.values.map((x, n) => (n === i ? e.target.value : x)) })} className={`${input} mx-1 !inline-block !w-28`} />;
                    return (
                        <li key={kind} className="flex items-start gap-3 py-3 text-base text-slate-900">
                            <input type="checkbox" id={`tell-${kind}`} checked={k.on} onChange={(e) => change(kind, { on: e.target.checked })} className="mt-3 h-5 w-5" aria-label={`Tell me: ${kind}`} />
                            <span className="leading-[2.75rem]">{SAY[kind](field)}</span>
                        </li>
                    );
                })}
            </ul>
            <label className="flex items-center gap-3 text-base text-slate-900"><input type="checkbox" checked={data.email} onChange={(e) => setData('email', e.target.checked)} className="h-5 w-5" />Send it by email too</label>
            {failed.length > 0 && <p role="alert" className="text-base text-red-700">{failed[0]}</p>}
        </RecordDialog>
    );
}
