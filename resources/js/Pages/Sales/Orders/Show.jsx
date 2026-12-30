import { VatOnly } from '@/lib/can';
import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { Banknote, MapPin, PackageCheck, Check } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/sales';
import MoneyDisplay from '@/Components/MoneyDisplay';
import StatusBadge from '@/Components/StatusBadge';
import ConfirmDialog from '@/Components/ConfirmDialog';
import CancelSpecial from '@/Components/CancelSpecial';
import EntityLink from '@/Components/EntityLink';
import RelatedLinks from '@/Components/RelatedLinks';
import PaymentDialog from '@/Components/Sales/PaymentDialog';
import FindRows from '@/Components/FindRows';

const money = (n) => Number(n || 0).toFixed(2);

function Step({ done, current, label }) {
    return (
        <div className="flex items-center gap-2">
            <span className={`flex h-6 w-6 items-center justify-center rounded-full text-xs font-bold ${done || current ? 'bg-emerald-600 text-white' : 'bg-slate-200 text-slate-500'}`}>
                {done ? <Check className="h-3.5 w-3.5" /> : <span className="h-2 w-2 rounded-full bg-current" />}
            </span>
            <span className={`text-xs font-semibold ${current ? 'text-slate-900' : done ? 'text-emerald-700' : 'text-slate-600'}`}>{label}</span>
        </div>
    );
}

export default function OrderShow({ order }) {
    const [tenderOpen, setTenderOpen] = useState(false);
    const [cancelOpen, setCancelOpen] = useState(false);
    const [cancelSpecial, setCancelSpecial] = useState(null);
    const paid = order.special?.deposit_state === 'held' ? order.special.deposit : 0;
    const left = Math.round((order.total_incl - paid) * 100) / 100;
    const waiting = order.status === 'confirmed' && order.lines.some((l) => l.waiting > 0);
    const [cancelling, setCancelling] = useState(false);
    const trace = [
        order.from_quote ? { type: 'quote', id: order.from_quote.id, label: order.from_quote.document_number } : null,
        { type: 'order', current: true, label: order.document_number },
        order.invoice
            ? { type: 'invoice', id: order.invoice.id, label: order.invoice.document_number }
            : order.status === 'cancelled' ? null : { type: 'invoice', pending: true, label: 'Invoice' },
    ].filter(Boolean);

    function cancel() {
        setCancelling(true);
        router.post(route('sales.orders.cancel', order.id), {}, { onFinish: () => { setCancelling(false); setCancelOpen(false); } });
    }

    const accountDefault = order.customer && !order.customer.is_walk_in && !order.customer.on_hold;

    return (
        <ModuleLayout
            navConfig={navConfig}
            title={order.document_number}
            breadcrumbs={[
                { label: 'Sell', href: route('modules.show', 'sales') },
                { label: 'Customer orders', href: route('sales.orders.index') },
                { label: order.document_number },
            ]}
        >
            <Head title={order.document_number} />

            <div className="max-w-3xl space-y-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <div className="flex items-center gap-3">
                            <h1 className="text-xl font-semibold text-slate-900">{order.document_number}</h1>
                            <StatusBadge status={order.status} label={order.status === 'confirmed' ? 'waiting for the customer' : undefined} />
                        </div>
                        <p className="mt-1 text-sm text-slate-500">
                            <EntityLink type="customer" id={order.customer?.id} label={order.customer?.name} className="font-medium" />
                            {' · '}{order.document_date}
                            {order.branch && <> · <EntityLink type="branch" id={order.branch.id} label={order.branch.name} muted /></>}
                            {order.from_quote && <> · from <EntityLink type="quote" id={order.from_quote.id} label={order.from_quote.document_number} mono /></>}
                        </p>
                        <div className="mt-3 flex items-center gap-4">
                            <Step done={!['cancelled', 'to_confirm'].includes(order.status)} current={order.status === 'confirmed'} label="Parts kept aside" />
                            <span className="h-px w-6 bg-slate-300" />
                            <Step done={!!order.invoice} current={!!order.invoice} label={order.invoice ? `Paid: ${order.invoice.document_number}` : 'Paid'} />
                            {order.status === 'cancelled' && <StatusBadge status="cancelled" />}
                        </div>
                    </div>
                    <div className="flex gap-2">
                        {order.invoice && (
                            <Link href={route('sales.invoices.show', order.invoice.id)} className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
                                Invoice {order.invoice.document_number}
                            </Link>
                        )}
                        {order.status === 'confirmed' && (
                            <>
                                <button onClick={() => (order.special ? setCancelSpecial(order.special) : setCancelOpen(true))} className="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50">Cancel</button>
                                <button disabled={waiting} title={waiting ? 'Some parts have not come in yet' : undefined} onClick={() => (left > 0 ? setTenderOpen(true) : router.post(route('sales.orders.fulfil', order.id), { payments: [] }))} className="inline-flex items-center gap-2 rounded-lg bg-orange-700 px-5 py-2.5 text-sm font-medium text-white hover:bg-orange-800">
                                    <Banknote className="w-4 h-4" />
                                    {left > 0 ? 'Take payment' : 'Hand over the parts'}
                                </button>
                            </>
                        )}
                    </div>
                </div>

                {order.status === 'to_confirm' && <p className="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-base text-amber-950">The customer ordered this online and waits for your answer. <Link href={route('sales.online-orders.index')} className="font-medium underline">Answer it</Link></p>}
                {order.online_by && <p className="text-base text-slate-800">Ordered online by {order.online_by}{order.order_number && `, their order number ${order.order_number}`}.{order.notes && ` “${order.notes}”`}</p>}
                {order.status === 'cancelled' && order.reason && <p className="text-base text-slate-800">Reason: {order.reason}</p>}

                {order.status === 'confirmed' && (
                    <div className="rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-800">
                        {waiting ? <>Some parts are still to come. They are on <Link href={route('inventory.reorder.index')} className="font-medium underline">What to order</Link> until they are bought.</> : 'The parts are kept aside for this customer. When they come to collect, press Take payment.'}
                    </div>
                )}

                <div className="rounded-xl border border-slate-100 bg-white overflow-hidden">
                    <FindRows><table className="w-full text-sm">
                        <thead>
                            <tr className="text-left text-xs text-slate-600 border-b border-slate-100">
                                <th className="px-4 py-2.5">Part</th>
                                <th className="px-2 py-2.5">Shelf</th>
                                <th className="px-2 py-2.5 text-right">Qty</th>
                                <th className="px-2 py-2.5 text-right">Price</th>
                                <th className="px-4 py-2.5 text-right">Total (incl)</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-50">
                            {order.lines.map((l, i) => (
                                <tr key={i}>
                                    <td className="px-4 py-2.5">{l.kit_ref && l.kit_ref !== order.lines[i - 1]?.kit_ref && <span className="mb-1 block text-sm font-semibold text-sky-800">{l.kit_name}</span>}<EntityLink type="part" id={l.part_id} label={l.part_number ?? l.description} mono className="font-semibold" /><span className="block text-xs text-slate-600">{l.description}</span></td>
                                    <td className="px-2 py-2.5 text-xs text-slate-500">
                                        {l.bin
                                            ? <span className="inline-flex items-center gap-1"><MapPin className="h-3 w-3" />{l.bin}</span>
                                            : <span className="text-slate-500">—</span>}
                                    </td>
                                    <td className="px-2 py-2.5 text-right tabular-nums">{l.qty}{l.waiting > 0 && order.status === 'confirmed' && <span className="block text-xs font-medium text-amber-900">{l.waiting} still to come</span>}</td>
                                    <td className="px-2 py-2.5 text-right tabular-nums text-slate-500">{money(l.unit_price)}</td>
                                    <td className="px-4 py-2.5 text-right tabular-nums font-medium"><MoneyDisplay amount={l.line_total_incl} /></td>
                                </tr>
                            ))}
                        </tbody>
                    </table></FindRows>
                </div>

                <div className="flex justify-end">
                    <dl className="w-56 space-y-1.5 text-sm">
                        <div className="flex justify-between text-slate-500"><dt>Subtotal (excl)</dt><dd className="tabular-nums">{money(order.subtotal_excl)}</dd></div>
                        {order.deposits_total > 0 && <div className="flex justify-between text-slate-600"><dt>Held for old units</dt><dd className="tabular-nums">{money(order.deposits_total)}</dd></div>}
                        <VatOnly amount={order.vat_amount}><div className="flex justify-between text-slate-500"><dt>VAT</dt><dd className="tabular-nums">{money(order.vat_amount)}</dd></div></VatOnly>
                        <div className="flex justify-between border-t border-slate-100 pt-2 text-base font-bold text-slate-900"><dt>Total</dt><dd className="tabular-nums"><MoneyDisplay amount={order.total_incl} /></dd></div>
                        {order.special?.deposit > 0 && <div className="flex justify-between text-slate-700"><dt>{{ held: 'Deposit paid', used: 'Deposit paid', given_back: 'Deposit given back', kept: 'Deposit kept' }[order.special.deposit_state]}</dt><dd className="tabular-nums">{money(order.special.deposit)}</dd></div>}
                        {paid > 0 && <div className="flex justify-between font-semibold text-slate-900"><dt>Still to pay</dt><dd className="tabular-nums">{money(left)}</dd></div>}
                    </dl>
                </div>

                <RelatedLinks
                    trace={trace}
                    groups={[
                        { title: 'Customer', items: order.customer ? [{ type: 'customer', id: order.customer.id, label: order.customer.name }] : [] },
                        { title: 'Parts', items: order.lines.filter((l) => l.part_id).map((l) => ({ type: 'part', id: l.part_id, label: l.part_number, mono: true })) },
                        { title: 'Branch', items: order.branch ? [{ type: 'branch', id: order.branch.id, label: order.branch.name }] : [] },
                    ]}
                />
            </div>

            <PaymentDialog
                open={tenderOpen}
                onClose={() => setTenderOpen(false)}
                title={`Fulfil ${order.document_number}`}
                subtitle={`${order.customer?.name ?? 'Customer'} · makes the invoice and takes the parts off the shelf`}
                total={left}
                customer={order.customer ?? {}}
                submitTo={route('sales.orders.fulfil', order.id)}
                submitLabel="Take payment"
                initialMode={accountDefault ? 'account' : 'cash'}
            />

            <CancelSpecial special={cancelSpecial} onClose={() => setCancelSpecial(null)} />

            <ConfirmDialog
                open={cancelOpen}
                title={`Cancel ${order.document_number}?`}
                message="The parts kept aside go back on sale."
                confirmLabel="Cancel order"
                destructive
                processing={cancelling}
                onConfirm={cancel}
                onCancel={() => setCancelOpen(false)}
            />
        </ModuleLayout>
    );
}
