import { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/purchasing';
import ConfirmDialog from '@/Components/ConfirmDialog';
import DataTable from '@/Components/DataTable';
import EntityLink from '@/Components/EntityLink';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { Card, day, Field, input, Pills, primary, quiet, useErrors } from '@/Components/MoneyPages';
import Select from '@/Components/Select';
import { STATE } from '@/Pages/Suppliers/PriceFiles';

const KINDS = [['up', 'Went up'], ['down', 'Went down'], ['new', 'New'], ['gone', 'Not in the file'], ['same', 'The same'], ['unknown', 'Not ours']];
const SAY = {
    gone: 'The supplier had these before, and they are not in this file.',
    unknown: 'We have no part with this number. Do you sell it? Add the part, or put their number on the part under Matching numbers, and load the file again.',
    new: 'This supplier had no price for these before.',
};

/** A new price file beside the prices used until now. */
export default function PriceChanges({ supplier, list, before, counts, jumps, jump, tab, rows, prices, mayPrice }) {
    const errors = useErrors();
    const [everything, setEverything] = useState(false);
    const [looked, setLooked] = useState(false);
    const [busy, setBusy] = useState(false);
    const [throwing, setThrowing] = useState(false);
    const at = [supplier.id, list.id];
    const look = (more) => router.get(route('suppliers.pricelists.changes', at), { tab, ...more }, { preserveScroll: true, preserveState: true, replace: true });
    const waits = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };
    const pending = list.status === 'pending';
    const left = list.skipped_count + list.double_count;

    const Pct = ({ r }) => (r.pct === null ? '—' : <span className={`font-medium tabular-nums ${r.pct > jump ? 'text-red-700' : 'text-slate-900'}`}>{r.pct > 0 ? '+' : ''}{r.pct}%</span>);
    const part = { key: 'part', label: 'Part', render: (r) => <><EntityLink type="part" id={r.part_id} label={r.part_number ?? r.number} mono /><span className="block text-slate-700">{r.description}</span></> };

    return (
        <ModuleLayout navConfig={navConfig} title={`New prices of ${supplier.name}`} breadcrumbs={[{ label: 'Buy', href: '/modules/purchasing' }, { label: 'Supplier prices', href: route('suppliers.pricelists.index') }, { label: list.name }]}>
            <Head title={`New prices of ${supplier.name}`} />
            <div className="space-y-5">
                <Card className="max-w-4xl">
                    <p className="text-base text-slate-800"><b className="font-semibold">{list.name}</b>, from {day(list.date)}. {STATE[list.status]}. {before ? <>Beside {before.name}.</> : 'This is the first price file of this supplier.'}{left > 0 && <> {left} {left === 1 ? 'row was' : 'rows were'} left out: {list.skipped_count} without a number or a price, {list.double_count} double.</>}</p>
                    {pending && (
                        <div className="mt-4 space-y-3 border-t border-slate-200 pt-4">
                            {jumps > 0 && <label className="flex items-start gap-3 text-base text-slate-900"><input type="checkbox" checked={looked} onChange={(e) => setLooked(e.target.checked)} className="mt-1 h-5 w-5" /><span>I looked at the <b className="font-semibold">{jumps === 1 ? 'one cost' : `${jumps} costs`}</b> that went up more than {jump}%.</span></label>}
                            {(counts.gone ?? 0) > 0 && <label className="flex items-start gap-3 text-base text-slate-900"><input type="checkbox" checked={everything} onChange={(e) => setEverything(e.target.checked)} className="mt-1 h-5 w-5" /><span>This file is everything they sell. <span className="text-slate-700">{everything ? `What is not in it (${counts.gone}) loses its cost at this supplier.` : `What is not in it (${counts.gone}) keeps its old cost.`}</span></span></label>}
                            {errors.looked && <p role="alert" className="text-base text-red-700">{errors.looked}</p>}
                            <div className="flex flex-wrap gap-2">
                                <button type="button" disabled={busy || (jumps > 0 && !looked)} title={jumps > 0 && !looked ? 'Tick first that you looked at the big ones' : undefined} className={primary} onClick={() => router.post(route('suppliers.pricelists.activate', at), { everything, looked }, waits)}>Use these prices</button>
                                <button type="button" disabled={busy} className={quiet} onClick={() => setThrowing(true)}>Throw this file away</button>
                            </div>
                        </div>
                    )}
                    {list.status === 'active' && mayPrice && tab !== 'prices' && <button type="button" className={`${primary} mt-4`} onClick={() => look({ tab: 'prices' })}>Now put our own prices right</button>}
                </Card>

                <Pills label="What to show" value={tab} onPick={(t) => look({ tab: t })} items={[...KINDS.map(([k, text]) => [k, `${text} (${counts[k] ?? 0})`]), ...(mayPrice ? [['prices', 'Our own prices']] : [])]} />
                {SAY[tab] && <p className="text-base text-slate-700">{SAY[tab]}</p>}

                {tab === 'prices'
                    ? <OurPrices key={`${prices?.list_id}-${prices?.way}-${prices?.which}`} prices={prices} at={at} look={look} active={list.status === 'active'} Pct={Pct} part={part} />
                    : <DataTable rows={rows.data} pagination={rows} emptyTitle="None" columns={[
                        part,
                        { key: 'number', label: 'Their number', render: (r) => <span className="font-mono">{r.number}</span> },
                        { key: 'old', label: 'Was', align: 'right', render: (r) => (r.old === null ? '—' : <MoneyDisplay amount={r.old} />) },
                        { key: 'new', label: 'Is now', align: 'right', render: (r) => (r.new === null ? '—' : <MoneyDisplay amount={r.new} className="font-medium" />) },
                        { key: 'pct', label: 'Change', align: 'right', render: (r) => <Pct r={r} /> },
                    ]} />}
            </div>
            <ConfirmDialog open={throwing} onCancel={() => setThrowing(false)} title="Throw this file away?" message="Nothing in it was used. The prices you have stay as they are." confirmLabel="Throw away" destructive onConfirm={() => router.delete(route('suppliers.pricelists.destroy', at))} />
        </ModuleLayout>
    );
}

function OurPrices({ prices, at, look, active, part }) {
    const [ticked, setTicked] = useState([]);
    const [busy, setBusy] = useState(false);
    if (!prices) return <Card><p className="text-base text-slate-800">You have no selling prices yet.</p></Card>;
    const { rows, counts, way, which, list_id } = prices;
    const again = (more) => look({ tab: 'prices', list_id, way, which, ...more });
    const can = rows.data.filter((r) => r.better !== null && Math.abs(r.better - r.price) > 0.004).map((r) => r.part_id);
    const all = can.length > 0 && can.every((id) => ticked.includes(id));
    const save = (data) => router.put(route('suppliers.pricelists.selling', at), { list_id, way, ...data }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: () => setTicked([]) });
    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-end gap-4">
                {prices.lists.length > 1 && <Field label="Which price list?"><Select value={list_id} onChange={(e) => again({ list_id: e.target.value, way: undefined })} className={input}>{prices.lists.map((l) => <option key={l.id} value={l.id}>{l.name}</option>)}</Select></Field>}
                <Field label="How to work out the new price?"><Select value={way} onChange={(e) => again({ way: e.target.value })} className={input}><option value="rules">With our own rules or mark-up</option><option value="same">Keep the mark-up each part has now</option></Select></Field>
            </div>
            <Pills label="Which parts" value={which} onPick={(w) => again({ which: w })} items={[['up', `Should go up (${counts.up})`], ['low', `Earn too little (${counts.low})`], ['all', `All with a typed price (${counts.all})`]]} />
            {prices.themselves > 0 && <p className="text-base text-slate-700">Parts in this file without a typed price: {prices.themselves}. Their price follows the cost by itself.</p>}
            {!active && <p role="status" className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-base text-amber-950">You can look now. To change your prices, use the new costs first.</p>}
            <div className="flex flex-wrap gap-2">
                <button type="button" disabled={busy || !active || ticked.length === 0} className={primary} onClick={() => save({ parts: ticked })}>Change the {ticked.length || ''} ticked prices</button>
                {counts.up > rows.data.length && <button type="button" disabled={busy || !active} className={quiet} onClick={() => save({ all: true })}>Raise all {counts.up} that should go up</button>}
            </div>
            <DataTable rows={rows.data} pagination={rows} emptyTitle="None" emptyMessage="No price needs a change here." columns={[
                { key: 'tick', label: <input type="checkbox" aria-label="Tick all on this page" checked={all} disabled={can.length === 0} onChange={() => setTicked(all ? [] : can)} className="h-5 w-5" />, render: (r) => <input type="checkbox" aria-label={`Tick ${r.part_number}`} disabled={!can.includes(r.part_id)} checked={ticked.includes(r.part_id)} onChange={() => setTicked(ticked.includes(r.part_id) ? ticked.filter((i) => i !== r.part_id) : [...ticked, r.part_id])} className="h-5 w-5" /> },
                part,
                { key: 'cost', label: 'Cost', align: 'right', render: (r) => <>{r.old_cost !== null && r.old_cost !== r.new_cost && <span className="block text-sm text-slate-600">was <MoneyDisplay amount={r.old_cost} /></span>}<MoneyDisplay amount={r.new_cost} /></> },
                { key: 'price', label: 'Our price now', align: 'right', render: (r) => <><MoneyDisplay amount={r.price} />{r.low && <span className="block text-sm font-medium text-red-700">Earns too little</span>}</> },
                { key: 'better', label: 'Should become', align: 'right', render: (r) => (r.better === null ? '—' : <MoneyDisplay amount={r.better} className="font-semibold" />) },
            ]} />
            <p className="text-sm text-slate-700">All prices here are before VAT.</p>
        </div>
    );
}
