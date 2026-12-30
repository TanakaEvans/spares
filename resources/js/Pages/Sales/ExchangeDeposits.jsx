import { useState } from 'react';
import { Head, useForm } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/sales';
import EntityLink from '@/Components/EntityLink';
import FormField from '@/Components/FormField';
import ListToolbar from '@/Components/ListToolbar';
import MoneyDisplay from '@/Components/MoneyDisplay';
import RecordDialog from '@/Components/RecordDialog';
import ConfirmDialog from '@/Components/ConfirmDialog';
import GiveDepositBack from '@/Components/GiveDepositBack';
import { Card, day, quiet, useErrors } from '@/Components/MoneyPages';
import Select from '@/Components/Select';
import FindRows from '@/Components/FindRows';
import { useCan } from '@/lib/can';
import { useListFilter } from '@/lib/listFilters';

/** Money held for old batteries, starters and calipers, and the old units that wait to go back. */
export default function ExchangeDeposits({ held, units, total, filters }) {
    const filter = useListFilter('sales.exchange-deposits.index', filters);
    const { can } = useCan();
    const errors = useErrors();
    const [back, setBack] = useState(null);
    const [keep, setKeep] = useState(null);
    const [picked, setPicked] = useState([]);
    const [sending, setSending] = useState(false);
    const form = useForm({});
    const send = useForm({ ids: [], to: '', money: '', into: 'cash' });

    return (
        <ModuleLayout navConfig={navConfig} title="Exchange deposits" breadcrumbs={[{ label: 'Sell', href: route('modules.show', 'sales') }, { label: 'Exchange deposits' }]}>
            <Head title="Exchange deposits" />
            <div className="space-y-5">
                {errors.deposit && <p role="alert" className="rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-red-800">{errors.deposit}</p>}
                <ListToolbar filters={filters} onFilter={filter} searchPlaceholder="Invoice, customer, phone or part" />
                <Card title="Deposits we hold">
                    {held.length === 0 ? <p className="text-slate-700">None. A deposit is asked when you sell a part that has one, unless the old unit comes in at once.</p> : (
                        <>
                            <p className="mb-3 text-slate-800">We hold <strong><MoneyDisplay amount={total} /></strong>. It belongs to the customers until they bring the old unit.</p>
                            <div className="overflow-x-auto"><FindRows><table className="w-full"><thead><tr><th>Date</th><th>Invoice</th><th>Customer</th><th>Part</th><th className="text-right">Deposit</th><th /></tr></thead>
                                <tbody>{held.map((d) => (
                                    <tr key={d.id}><td>{day(d.date)}</td><td><EntityLink type="invoice" id={d.invoice_id} label={d.invoice} mono /></td><td><EntityLink type="customer" id={d.customer_id} label={d.customer} /></td>
                                        <td>{d.qty !== 1 && `${d.qty} × `}<EntityLink type="part" id={d.part_id} label={d.part_number} mono /></td><td className="text-right tabular-nums"><MoneyDisplay amount={d.amount} /></td>
                                        <td className="text-right"><span className="inline-flex gap-2">
                                            {can('sales.exchange-deposits.give-back') && <button type="button" className={quiet} onClick={() => setBack(d)}>Old unit is here</button>}
                                            {d.may_keep && can('sales.exchange-deposits.keep') && <button type="button" className={quiet} onClick={() => setKeep(d)}>Keep the money</button>}
                                        </span></td></tr>
                                ))}</tbody></table></FindRows></div>
                        </>
                    )}
                </Card>
                <Card title="Old units here">
                    {units.length === 0 ? <p className="text-slate-700">No old units are waiting.</p> : (
                        <>
                            <div className="overflow-x-auto"><FindRows><table className="w-full"><thead><tr><th className="w-10" /><th>Came in</th><th>Part</th><th>From</th><th>Branch</th></tr></thead>
                                <tbody>{units.map((d) => (
                                    <tr key={d.id}><td><input type="checkbox" aria-label={`Choose ${d.part_number}`} checked={picked.includes(d.id)} onChange={(e) => setPicked(e.target.checked ? [...picked, d.id] : picked.filter((x) => x !== d.id))} /></td>
                                        <td>{day(d.unit_in_on)}</td><td>{d.qty !== 1 && `${d.qty} × `}<EntityLink type="part" id={d.part_id} label={d.part_number} mono /> {d.description}</td><td><EntityLink type="customer" id={d.customer_id} label={d.customer} /></td><td>{d.branch}</td></tr>
                                ))}</tbody></table></FindRows></div>
                            {can('sales.exchange-deposits.send') && <button type="button" className={`${quiet} mt-3`} disabled={picked.length === 0} title={picked.length ? undefined : 'Tick the old units first'} onClick={() => { send.setData('ids', picked); setSending(true); }}>Send away ({picked.length})</button>}
                        </>
                    )}
                </Card>
            </div>
            <GiveDepositBack deposit={back} onClose={() => setBack(null)} />
            <ConfirmDialog open={!!keep} title="Keep this deposit?" message="The time for the old unit has passed. The money becomes income of the shop, and the customer can no longer get it back here." confirmLabel="Keep the money"
                processing={form.processing} onCancel={() => setKeep(null)} onConfirm={() => form.post(route('sales.exchange-deposits.keep', keep.id), { preserveScroll: true, onFinish: () => setKeep(null) })} />
            <RecordDialog open={sending} onClose={() => setSending(false)} title={`Send ${send.data.ids.length} old unit${send.data.ids.length === 1 ? '' : 's'} away`} submitLabel="Send" processing={send.processing}
                onSubmit={() => send.post(route('sales.exchange-deposits.send'), { preserveScroll: true, onSuccess: () => { setSending(false); setPicked([]); send.reset(); } })}>
                <FormField label="Who takes them?" htmlFor="ed-to" required error={send.errors.to}><input id="ed-to" maxLength={150} value={send.data.to} onChange={(e) => send.setData('to', e.target.value)} placeholder="Supplier or scrap dealer" /></FormField>
                <FormField label="Money they paid us" htmlFor="ed-money" error={send.errors.money ?? send.errors.deposit} help="Leave empty when they paid nothing"><input id="ed-money" type="number" min="0" step="0.01" value={send.data.money} onChange={(e) => send.setData('money', e.target.value)} /></FormField>
                {Number(send.data.money) > 0 && <FormField label="Where did it go?" htmlFor="ed-into"><Select id="ed-into" value={send.data.into} onChange={(e) => send.setData('into', e.target.value)}><option value="cash">Into the till</option><option value="bank">Into the bank</option></Select></FormField>}
            </RecordDialog>
        </ModuleLayout>
    );
}
