import { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { RefreshCw } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/inventory';
import DataTable from '@/Components/DataTable';
import EntityLink from '@/Components/EntityLink';
import ListToolbar from '@/Components/ListToolbar';
import MoneyDisplay from '@/Components/MoneyDisplay';
import RecordDialog from '@/Components/RecordDialog';
import { money } from '@/Components/Pos/posMath';
import { day, Field, input, Pills, quiet } from '@/Components/MoneyPages';
import { useCan } from '@/lib/can';
import { useListFilter } from '@/lib/listFilters';
import { place } from '@/lib/local';

const number = (n) => Number(n).toLocaleString(place());

/** Which stock earns and which stands still. */
export default function StockHealth({ tab, tabs, filters, days, totals, workedAt, types, rows, manyBranches }) {
    const { can } = useCan();
    const go = useListFilter('inventory.health.index', filters);
    const [clear, setClear] = useState(null);
    const [watch, setWatch] = useState(null);
    const [busy, setBusy] = useState(false);
    const costs = can('see.cost');
    const explain = {
        little: `They sell, and there is less than ${days.little} days left.`,
        fast: `Together they made most of your profit in the last ${days.health} days. Never run out of these.`,
        slow: `Nobody bought them for ${days.slow} days or more.`,
        dead: `Nobody bought them for ${days.dead} days or more. Clear them out and use the money for parts that sell.`,
        much: `There is enough for more than ${days.much} days. Do not order these now.`,
        types: `What each part type earned in a year for each ${money(100)} on the shelf, going by the last ${days.health} days.`,
    }[tab];

    const still = ['slow', 'dead', 'much'].includes(tab);
    const columns = [
        { key: 'part_number', label: 'Part', render: (r) => <><EntityLink type="part" id={r.part_id} label={r.part_number} mono className="font-semibold" /><span className="block text-sm text-slate-600">{r.description}{manyBranches && ` · ${r.branch}`}</span></> },
        { key: 'qty', label: 'In stock', align: 'right', sortable: 'qty', render: (r) => <>{number(r.qty)}{r.on_order > 0 && <span className="block text-sm text-slate-600">{number(r.on_order)} on order</span>}</> },
        still && costs && { key: 'value', label: 'Money in it', align: 'right', sortable: 'value', render: (r) => <MoneyDisplay amount={r.value} /> },
        tab === 'much' && { key: 'spare_qty', label: 'More than you need', align: 'right', sortable: 'spare_value', render: (r) => <>{number(r.spare_qty)}{costs && <span className="block text-sm text-slate-600"><MoneyDisplay amount={r.spare_value} /></span>}</> },
        tab !== 'dead' && { key: 'sold', label: `Sold in ${days.health} days`, align: 'right', sortable: 'sold', render: (r) => number(r.sold) },
        tab === 'fast' && costs && { key: 'profit', label: 'Profit', align: 'right', sortable: 'profit', render: (r) => <MoneyDisplay amount={r.profit} /> },
        ['little', 'fast', 'much'].includes(tab) && { key: 'days_left', label: 'Days left', align: 'right', sortable: 'days_left', render: (r) => r.days_left === null ? '—' : <span className={r.days_left < days.little ? 'font-semibold text-red-800' : ''}>{number(r.days_left)}</span> },
        still && { key: 'last_sold_on', label: 'Last sold', sortable: 'last_sold_on', render: (r) => r.last_sold_on ? day(r.last_sold_on) : 'Never' },
        still && { key: 'price', label: 'Price now', align: 'right', render: (r) => r.price === null ? '—' : <MoneyDisplay amount={r.price} /> },
        { key: 'act', label: '', align: 'right', render: (r) => still
            ? can('sales.clear-out.store') && <button type="button" className={quiet} onClick={() => setClear(r)}>Clear out</button>
            : ['little', 'fast'].includes(tab) && can('inventory.stock.reorder-levels') && r.level_id && <button type="button" className={quiet} onClick={() => setWatch(r)}>{r.lowest > 0 ? `Lowest: ${number(r.lowest)}` : 'Watch this part'}</button> },
    ].filter(Boolean);

    const typeColumns = [
        { key: 'name', label: 'Part type', render: (t) => <span className="font-semibold text-slate-900">{t.name}</span> },
        { key: 'parts', label: 'Parts', align: 'right', render: (t) => number(t.parts) },
        { key: 'value', label: 'Money in stock', align: 'right', render: (t) => <MoneyDisplay amount={t.value} /> },
        { key: 'dead_value', label: 'Of that, dead', align: 'right', render: (t) => t.dead_value > 0 ? <MoneyDisplay amount={t.dead_value} /> : '—' },
        { key: 'profit', label: `Profit in ${days.health} days`, align: 'right', render: (t) => <MoneyDisplay amount={t.profit} /> },
        { key: 'return_pct', label: `For each ${money(100)}, in a year`, align: 'right', render: (t) => t.return_pct === null ? '—' : <span className={t.return_pct < 20 ? 'font-semibold text-red-800' : 'font-semibold'}>{money(t.return_pct)}</span> },
    ];

    return (
        <ModuleLayout navConfig={navConfig} title="Stock health" breadcrumbs={[{ label: 'Stock', href: route('modules.show', 'inventory') }, { label: 'Stock health' }]}
            actions={can('inventory.health.refresh') && <button type="button" disabled={busy} className={quiet} onClick={() => router.post(route('inventory.health.refresh'), {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}><RefreshCw className={`h-4 w-4 ${busy ? 'animate-spin' : ''}`} />{busy ? 'Working it out…' : 'Work it out again'}</button>}>
            <Head title="Stock health" />
            <div className="space-y-4">
                {costs && (
                    <dl className="grid gap-px overflow-hidden rounded-xl border border-slate-200 bg-slate-200 sm:grid-cols-2 lg:grid-cols-4">
                        {[['On the shelf', totals.value], ['Slow', totals.slow, 'slow'], ['Dead', totals.dead, 'dead'], ['More than you need', totals.spare, 'much']].map(([label, amount, to]) => (
                            <div key={label} className="bg-white p-4"><dt className="text-base text-slate-700">{label}</dt>
                                <dd className="text-2xl font-semibold tabular-nums text-slate-900">{to && amount > 0 ? <button type="button" className="underline decoration-slate-300 underline-offset-4 hover:decoration-slate-900" onClick={() => go({ tab: to, type: undefined })}><MoneyDisplay amount={amount} /></button> : <MoneyDisplay amount={amount} />}</dd></div>
                        ))}
                    </dl>
                )}
                <Pills label="What to look at" value={tab} onPick={(t) => router.get(route('inventory.health.index'), { tab: t }, { preserveState: true, preserveScroll: true })} items={Object.entries(tabs).filter(([k]) => costs || k !== 'types')} />
                <p className="text-base text-slate-700">{explain}{workedAt && ` Worked out ${new Date(workedAt).toLocaleString(place(), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })}.`}</p>
                {tab === 'types'
                    ? <DataTable columns={typeColumns} rows={types} emptyTitle="No stock yet" />
                    : <>
                        <ListToolbar filters={filters} onFilter={go} searchPlaceholder="Part number or name" exportRoute={can('inventory.health.export') ? 'inventory.health.export' : undefined} />
                        <DataTable columns={columns} rows={rows.data} pagination={rows} sorting={{ filters, onFilter: go }} emptyTitle="Nothing here"
                            emptyMessage={tab === 'fast' ? 'Come back when there are some sales.' : 'Good: no part of your stock is like this.'} />
                    </>}
            </div>
            {clear && <ClearOut key={clear.id} row={clear} costs={costs} onClose={() => setClear(null)} />}
            {watch && <Watch key={watch.id} row={watch} days={days} onClose={() => setWatch(null)} />}
        </ModuleLayout>
    );
}

function ClearOut({ row, costs, onClose }) {
    const form = useForm({ price: row.suggested ?? '', supervisor_username: '', supervisor_password: '' });
    const { data, setData, errors } = form;
    const under = row.cost !== null && Number(data.price) > 0 && Number(data.price) < row.cost - 0.01;
    return (
        <RecordDialog open onClose={onClose} title="Clear out" submitLabel="Save this price" processing={form.processing} dirty={form.isDirty}
            onSubmit={() => form.post(route('sales.clear-out.store', row.id), { preserveScroll: true, onSuccess: onClose })}>
            <p className="text-base text-slate-900"><b className="font-mono font-semibold">{row.part_number}</b> {row.description}</p>
            <p className="text-base text-slate-800">{number(row.spare_qty)} to get rid of. {row.price !== null && `The price now is ${money(row.price)}.`} {costs && row.cost !== null && `It cost you ${money(row.cost)}, both with VAT.`}</p>
            <Field label="New price for the customer" hint="On the usual price list. Customers with their own price list keep theirs." error={errors.price}><input type="number" min="0.01" step="0.01" required autoFocus value={data.price} onChange={(e) => setData('price', e.target.value)} className={input} /></Field>
            {under && <p className="text-base font-medium text-red-800">This is less than the part cost you.</p>}
            {errors.approval && (
                <div className="space-y-3 rounded-lg border border-amber-300 bg-amber-50 p-4">
                    <p role="alert" className="text-base text-amber-950">{errors.approval}</p>
                    <Field label="Supervisor's user name"><input value={data.supervisor_username} autoComplete="off" onChange={(e) => setData('supervisor_username', e.target.value)} className={input} /></Field>
                    <Field label="Password"><input type="password" value={data.supervisor_password} autoComplete="new-password" onChange={(e) => setData('supervisor_password', e.target.value)} className={input} /></Field>
                </div>
            )}
        </RecordDialog>
    );
}

function Watch({ row, days, onClose }) {
    const form = useForm({ reorder_point: row.lowest > 0 ? row.lowest : row.keep, reorder_qty: row.order });
    const { data, setData, errors } = form;
    return (
        <RecordDialog open onClose={onClose} title="Watch this part" processing={form.processing} dirty={form.isDirty}
            description="When there are too few left, it comes on What to order by itself."
            onSubmit={() => form.patch(route('inventory.stock.reorder-levels', row.level_id), { preserveScroll: true, onSuccess: onClose })}>
            <p className="text-base text-slate-900"><b className="font-mono font-semibold">{row.part_number}</b> {row.description}</p>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Order more when we have" hint={`${row.keep} lasts about ${days.little} days.`} error={errors.reorder_point}><input type="number" min="0" step="1" required autoFocus value={data.reorder_point} onChange={(e) => setData('reorder_point', e.target.value)} className={input} /></Field>
                <Field label="How many to order" hint={`${row.order} lasts about ${days.order} days.`} error={errors.reorder_qty}><input type="number" min="0" step="1" required value={data.reorder_qty} onChange={(e) => setData('reorder_qty', e.target.value)} className={input} /></Field>
            </div>
        </RecordDialog>
    );
}
