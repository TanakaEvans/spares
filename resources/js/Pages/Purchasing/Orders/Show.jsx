import { today } from '@/lib/local';
import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowRight, PackageCheck, Send, TriangleAlert, XCircle } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/purchasing';
import ConfirmDialog from '@/Components/ConfirmDialog';
import MoneyDisplay from '@/Components/MoneyDisplay';
import PrintButton from '@/Components/PrintButton';
import SendButton from '@/Components/SendButton';
import StatusBadge from '@/Components/StatusBadge';
import EntityLink from '@/Components/EntityLink';
import NextStep from '@/Components/NextStep';
import { useCan } from '@/lib/can';
import RelatedLinks from '@/Components/RelatedLinks';
import FindRows from '@/Components/FindRows';

export default function OrderShow({ order }) {
    const { approval } = order;
    const [confirm, setConfirm] = useState(null); // {action, title, message, destructive}

    const asked = [...new Map(order.lines.filter((l) => l.for_requisition).map((l) => [l.for_requisition.id, l.for_requisition])).values()];
    const trace = [
        ...asked.map((r) => ({ type: 'requisition', id: r.id, label: r.number })),
        { type: 'purchase_order', current: true, label: order.po_number },
        ...(order.grns.length > 0
            ? order.grns.map((g) => ({ type: 'grn', id: g.id, label: g.grn_number }))
            : [{ type: 'grn', pending: true, label: 'Goods received' }]),
        ...(order.invoices.length > 0
            ? order.invoices.map((i) => ({ type: 'supplier_invoice', id: i.id, label: i.supplier_ref }))
            : [{ type: 'supplier_invoice', pending: true, label: 'Supplier invoice' }]),
        ...(order.payments.length > 0
            ? order.payments.map((p) => ({ type: 'payment', id: p.id, label: p.payment_number }))
            : [{ type: 'payment', pending: true, label: 'Payment' }]),
    ];
    const groups = [
        { title: 'Supplier', items: [{ type: 'supplier', id: order.supplier?.id, label: order.supplier?.name }] },
        { title: 'Parts', items: order.lines.map((l) => ({ type: 'part', id: l.part_id, label: l.part_number, mono: true })) },
        { title: 'Journal', items: order.grns.filter((g) => g.gl_journal_id).map((g) => ({ type: 'journal', id: g.gl_journal_id, label: g.journal_number ?? `Journal #${g.gl_journal_id}`, mono: true })) },
        { title: 'Branch', items: [{ type: 'branch', id: order.branch_id, label: order.branch }] },
        { title: 'Buyer', items: order.buyer ? [{ type: 'user', id: order.buyer_id, label: order.buyer }] : [] },
    ];

    function transition(action) {
        router.post(route('purchasing.orders.transition', order.id), { action }, {
            preserveScroll: true,
            onFinish: () => setConfirm(null),
        });
    }

    const STEPS = ['Ordered', 'Goods received', 'Closed'];
    const isOverdue = order.is_receivable && order.expected_date && String(order.expected_date).slice(0, 10) < today();
    const stepIndex = { draft: -1, submitted: 0, confirmed: 0, partial: 1, received: 1, closed: 2 }[order.status] ?? -1;
    const uninvoiced = order.grns.find((g) => g.can_invoice);
    const { can } = useCan();

    const waiting = approval?.status === 'waiting';
    const next = order.status === 'draft' && !waiting && can('purchasing.orders.transition') ? {
        text: 'place this order. Then print it and give it to the supplier.',
        main: { label: 'Place order', icon: Send, onClick: () => transition('submit') },
    } : order.is_receivable ? {
        text: order.status === 'partial' ? 'receive the rest when it arrives.' : 'when the goods arrive, count them in here.',
        main: can('purchasing.grns.create') ? { label: 'Receive goods', icon: PackageCheck, href: route('purchasing.grns.create', order.id) } : null,
        others: uninvoiced && can('purchasing.invoices.create') ? [{ label: 'Enter supplier invoice', href: route('purchasing.invoices.create', uninvoiced.id) }] : [],
    } : uninvoiced && can('purchasing.invoices.create') ? {
        text: "enter the supplier's invoice for these goods.",
        main: { label: 'Enter supplier invoice', href: route('purchasing.invoices.create', uninvoiced.id) },
    } : null;

    return (
        <ModuleLayout
            navConfig={navConfig}
            title={order.po_number}
            breadcrumbs={[
                { label: 'Purchasing', href: route('modules.show', 'purchasing') },
                { label: 'Orders to suppliers', href: route('purchasing.orders.index') },
                { label: order.po_number },
            ]}
        >
            <Head title={order.po_number} />

            <div className="space-y-5">
                {waiting && <p className="rounded-xl border border-amber-200 bg-amber-50 p-4 text-base text-amber-900"><strong>Waiting for approval.</strong> The order is placed the moment somebody approves it. You get a message.</p>}
                {approval?.status === 'declined' && <p className="rounded-xl border border-red-200 bg-red-50 p-4 text-base text-red-800"><strong>Not approved.</strong> {approval.answer || 'No reason was given.'} You can cancel this order and make a smaller one.</p>}
                {next && <NextStep main={next.main} others={next.others}>{next.text}</NextStep>}
                <div className="bg-white rounded-xl shadow-sm border border-slate-100 p-6">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <div className="flex items-center gap-2.5 flex-wrap">
                                <h1 className="font-mono text-2xl font-semibold text-slate-900">{order.po_number}</h1>
                                <StatusBadge status={order.status} />
                            </div>
                            <p className="text-sm text-slate-500 mt-1 flex flex-wrap items-center gap-x-1.5">
                                <EntityLink type="supplier" id={order.supplier?.id} label={order.supplier?.name} className="font-medium" />
                                <span>· deliver to</span>
                                <EntityLink type="branch" id={order.branch_id} label={order.branch} />
                                <span>· ordered {order.order_date}</span>
                                {order.expected_date && <span>· expected {order.expected_date}</span>}
                                {order.buyer && (
                                    <>
                                        <span>· buyer</span>
                                        <EntityLink type="user" id={order.buyer_id} label={order.buyer} />
                                    </>
                                )}
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {order.status !== 'draft' && <PrintButton href={route('purchasing.orders.print', order.id)} label="Print order" />}
                            {order.status !== 'draft' && <SendButton kind="order" id={order.id} />}
                            {['draft', 'submitted'].includes(order.status) && (
                                <button
                                    onClick={() => setConfirm({ action: 'cancel', title: `Cancel ${order.po_number}?`, message: 'The order is cancelled and cannot be received against.', destructive: true })}
                                    className="inline-flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium text-red-600 hover:bg-red-50"
                                >
                                    <XCircle className="w-4 h-4" />
                                    Cancel
                                </button>
                            )}
                        </div>
                    </div>

                    {order.status !== 'cancelled' && (
                        <ol className="mt-5 flex flex-wrap items-center gap-2 text-xs">
                            {STEPS.map((step, i) => (
                                <li key={step} className="flex items-center gap-2">
                                    <span className={`rounded-md px-2.5 py-1 ${
                                        i < stepIndex ? 'bg-green-50 text-green-700 border border-green-200'
                                            : i === stepIndex ? 'bg-orange-700 text-white font-semibold'
                                                : 'border border-dashed border-slate-300 text-slate-600'
                                    }`}>
                                        {step}{step === 'received' && order.status === 'partial' ? ' (partial)' : ''}
                                    </span>
                                    {i < STEPS.length - 1 && <ArrowRight className="h-3.5 w-3.5 text-slate-500" />}
                                </li>
                            ))}
                        </ol>
                    )}

                    {isOverdue && (
                        <div role="alert" className="mt-4 flex items-center gap-2 rounded-lg bg-red-50 border border-red-200 px-4 py-2.5 text-sm text-red-700">
                            <TriangleAlert className="w-4 h-4 shrink-0" />
                            This order is past its expected date and still isn't fully received — chase the supplier or update the date.
                        </div>
                    )}
                </div>

                <div className="bg-white rounded-xl shadow-sm border border-slate-100 overflow-x-auto">
                    <FindRows><table className="w-full text-sm">
                        <thead>
                            <tr className="text-left text-xs text-slate-600 border-b border-slate-100">
                                <th className="px-6 py-3">Part</th>
                                <th className="px-3 py-3">Description</th>
                                <th className="px-3 py-3 text-right">Ordered</th>
                                <th className="px-3 py-3 text-right">Received</th>
                                <th className="px-3 py-3 text-right">Outstanding</th>
                                <th className="px-3 py-3 text-right">Unit Cost</th>
                                <th className="px-6 py-3 text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-50">
                            {order.lines.map((l) => (
                                <tr key={l.id}>
                                    <td className="px-6 py-2.5">
                                        <EntityLink type="part" id={l.part_id} label={l.part_number} mono className="font-semibold" />
                                    </td>
                                    <td className="px-3 py-2.5 text-slate-600">{l.description}</td>
                                    <td className="px-3 py-2.5 text-right tabular-nums">{l.qty_ordered}{l.buy_unit && <span className="block text-xs text-slate-600">{l.buy_unit} of {l.buy_factor}</span>}{l.for_job && <span className="block text-sm">For job <EntityLink type="job" id={l.for_job.id} label={l.for_job.job_number} mono /></span>}{l.for_requisition && <span className="block text-sm">For <EntityLink type="requisition" id={l.for_requisition.id} label={l.for_requisition.number} mono /></span>}{l.for_customer && <Link href={route('sales.orders.show', l.for_customer.order_id)} className="block text-xs font-medium text-orange-800 underline">for {l.for_customer.order}</Link>}</td>
                                    <td className="px-3 py-2.5 text-right tabular-nums text-green-700">{l.qty_received}</td>
                                    <td className="px-3 py-2.5 text-right tabular-nums text-slate-500">{l.qty_outstanding}</td>
                                    <td className="px-3 py-2.5 text-right tabular-nums"><MoneyDisplay amount={l.unit_cost} /></td>
                                    <td className="px-6 py-2.5 text-right tabular-nums"><MoneyDisplay amount={l.line_total} /></td>
                                </tr>
                            ))}
                        </tbody>
                        <tfoot>
                            <tr className="border-t-2 border-slate-200">
                                <td colSpan={6} className="px-6 py-3 text-right font-semibold text-slate-700">Order total</td>
                                <td className="px-6 py-3 text-right font-bold text-lg tabular-nums"><MoneyDisplay amount={order.total} /></td>
                            </tr>
                        </tfoot>
                    </table></FindRows>
                </div>

                {order.grns.length > 0 && (
                    <div className="bg-white rounded-xl shadow-sm border border-slate-100 p-5">
                        <h2 className="text-base font-semibold text-slate-900 mb-3">Goods received</h2>
                        <FindRows><ul className="divide-y divide-slate-50 text-sm">
                            {order.grns.map((g) => (
                                <li key={g.id} className="py-2 flex items-center gap-3">
                                    <EntityLink type="grn" id={g.id} label={g.grn_number} mono className="font-semibold" />
                                    <span className="text-slate-600">{g.received_date}</span>
                                    <StatusBadge status={g.status} />
                                    {g.gl_journal_id && <EntityLink type="journal" id={g.gl_journal_id} label={g.journal_number ?? `Journal #${g.gl_journal_id}`} mono muted className="text-xs" />}
                                    {g.status === 'posted' && !g.invoiced && (
                                        <Link
                                            href={route('purchasing.invoices.create', g.id)}
                                            className="ml-auto text-xs font-semibold text-orange-700 hover:underline"
                                        >
                                            Enter supplier invoice →
                                        </Link>
                                    )}
                                </li>
                            ))}
                        </ul></FindRows>
                    </div>
                )}

                {order.invoices.length > 0 && (
                    <div className="bg-white rounded-xl shadow-sm border border-slate-100 p-5">
                        <h2 className="text-base font-semibold text-slate-900 mb-3">Supplier Invoices</h2>
                        <FindRows><ul className="divide-y divide-slate-50 text-sm">
                            {order.invoices.map((i) => (
                                <li key={i.id} className="py-2 flex items-center gap-3">
                                    <EntityLink type="supplier_invoice" id={i.id} label={i.supplier_ref} mono className="font-semibold" />
                                    <span className="font-mono text-xs text-slate-600">{i.invoice_number}</span>
                                    <StatusBadge status={i.status} />
                                    <span className="ml-auto tabular-nums"><MoneyDisplay amount={i.total} /></span>
                                </li>
                            ))}
                        </ul></FindRows>
                    </div>
                )}

                <RelatedLinks trace={trace} groups={groups} />
            </div>

            <ConfirmDialog
                open={confirm !== null}
                title={confirm?.title}
                message={confirm?.message}
                destructive={confirm?.destructive}
                confirmLabel={confirm?.action === 'cancel' ? 'Cancel Order' : 'Submit'}
                onConfirm={() => transition(confirm.action)}
                onCancel={() => setConfirm(null)}
            />
        </ModuleLayout>
    );
}
