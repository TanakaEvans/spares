import { useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import EntityLink from '@/Components/EntityLink';
import MoneyDisplay from '@/Components/MoneyDisplay';
import RecordDialog from '@/Components/RecordDialog';
import StatusBadge from '@/Components/StatusBadge';
import { Field, input } from '@/Components/MoneyPages';
import { day, place } from '@/lib/local';

const none = <span className="text-slate-500">—</span>;
const time = (at) => new Date(at).toLocaleString(place(), { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });

function Cell({ row, col }) {
    const v = row[col.key];
    if (v === null || v === undefined || v === '') return none;
    switch (col.type) {
        case 'link': return <EntityLink type={col.link === '*' ? row[`${col.key}_type`] : col.link} id={row[`${col.key}_id`]} label={v} mono={col.mono} />;
        case 'date': return <span className="whitespace-nowrap">{day(v)}</span>;
        case 'time': return <span className="whitespace-nowrap">{time(v)}</span>;
        case 'number': return Number(v).toLocaleString(place(), { maximumFractionDigits: 2 });
        case 'percent': return `${Number(v).toLocaleString(place(), { maximumFractionDigits: 1 })}%`;
        case 'money': return <MoneyDisplay amount={v} />;
        case 'status': return <StatusBadge status={v} />;
        default: return v;
    }
}

const button = (main) => `inline-flex min-h-10 items-center whitespace-nowrap rounded-lg px-3 text-sm font-medium ${main ? 'bg-orange-700 text-white hover:bg-orange-800' : 'border border-slate-300 bg-white text-slate-800 hover:bg-slate-50'}`;

/** A car goes back to its owner. */
function HandOver({ action, onClose }) {
    const form = useForm({ collected_by: action.name ?? '', returned: '' });
    return (
        <RecordDialog open onClose={onClose} title="Give the car back" submitLabel="Car handed over" processing={form.processing} submitDisabled={!form.data.collected_by.trim()}
            onSubmit={() => form.post(action.url, { preserveScroll: true, onSuccess: onClose })}>
            <Field label="Who takes the car?" error={form.errors.collected_by ?? form.errors.check}><input autoFocus maxLength={100} value={form.data.collected_by} onChange={(e) => form.setData('collected_by', e.target.value)} className={input} /></Field>
            <Field label="Given back with it: keys, old parts (may stay empty)" error={form.errors.returned}><input maxLength={500} value={form.data.returned} onChange={(e) => form.setData('returned', e.target.value)} className={input} /></Field>
        </RecordDialog>
    );
}

function Actions({ items }) {
    const [asking, setAsking] = useState(null);
    return (
        <span className="flex justify-end gap-2" onClick={(e) => e.stopPropagation()}>
            {items.map((a) => (a.href ? <Link key={a.label} href={a.href} className={button(a.main)}>{a.label}</Link>
                : a.file ? <a key={a.label} href={a.file} target="_blank" rel="noreferrer" className={button(a.main)}>{a.label}</a>
                    : <button key={a.label} type="button" className={button(a.main)} onClick={() => (a.ask ? setAsking(a) : router.post(a.url, a.data ?? {}, { preserveScroll: true }))}>{a.label}</button>))}
            {asking && <HandOver action={asking} onClose={() => setAsking(null)} />}
        </span>
    );
}

/** The columns the server described (App\Support\ListPage), ready for DataTable. */
export function columnsFor(columns, rows) {
    const cols = columns.map((c) => ({ key: c.key, label: c.label, sortable: c.sortable, align: ['number', 'money', 'percent'].includes(c.type) ? 'right' : undefined, render: (row) => <Cell row={row} col={c} /> }));
    return rows?.some((r) => r.actions?.length) ? [...cols, { key: 'actions', label: '', align: 'right', render: (row) => (row.actions?.length ? <Actions items={row.actions} /> : null) }] : cols;
}

/** What went wrong with a button in the list; forms show their own. */
export function ListErrors() {
    const { errors } = usePage().props;
    const first = Object.values(errors ?? {})[0];
    return first ? <p role="alert" className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-base text-red-800">{first}</p> : null;
}

export function Buttons({ items = [] }) {
    if (!items.length) return null;
    return (
        <div className="flex flex-wrap gap-2">
            {items.map((b) => (b.post ? <button key={b.route} type="button" onClick={() => router.post(route(b.route), {}, { preserveScroll: true })} className={button(b.main)}>{b.label}</button>
                : <Link key={b.route} href={route(b.route, b.params ?? {})} className={`${button(b.main)} min-h-11 text-base`}>{b.label}</Link>))}
        </div>
    );
}

const TONES = { red: 'text-red-700', amber: 'text-amber-800', emerald: 'text-emerald-700' };

/** One figure; with a route it opens the list behind it. */
export function Tile({ tile }) {
    const inside = (
        <>
            <span className="text-sm font-medium text-slate-700">{tile.label}</span>
            <span className={`mt-1 block whitespace-nowrap text-2xl font-semibold tabular-nums ${TONES[tile.tone] ?? 'text-slate-900'}`}>
                {tile.type === 'money' ? <MoneyDisplay amount={tile.value} /> : `${Number(tile.value).toLocaleString(place())}${tile.type === 'percent' ? '%' : ''}`}
            </span>
        </>
    );
    const look = 'block rounded-xl border border-slate-200 bg-white p-4';
    return tile.route ? <Link href={route(tile.route, tile.params ?? {})} className={`${look} outline-none hover:border-orange-600 focus-visible:border-orange-600`}>{inside}</Link> : <div className={look}>{inside}</div>;
}
