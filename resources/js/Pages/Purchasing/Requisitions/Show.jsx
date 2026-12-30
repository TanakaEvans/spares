import { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { Pencil, Send, ShoppingCart, Undo2, XCircle } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/purchasing';
import ApprovalList from '@/Components/ApprovalList';
import ConfirmDialog from '@/Components/ConfirmDialog';
import EntityLink from '@/Components/EntityLink';
import MoneyDisplay from '@/Components/MoneyDisplay';
import NextStep from '@/Components/NextStep';
import PrintButton from '@/Components/PrintButton';
import StatusBadge from '@/Components/StatusBadge';
import { useCan } from '@/lib/can';
import { day } from '@/lib/local';

/** One requisition: what was asked, who said yes, and how far each part is. */
export default function RequisitionShow({ requisition: r, may, question, waits_for: waitsFor }) {
    const { can } = useCan();
    const [asking, setAsking] = useState(false);
    const go = (action) => router.post(route(`purchasing.requisitions.${action}`, r.id), {}, { preserveScroll: true, onFinish: () => setAsking(false) });
    const cost = r.lines.some((l) => l.estimated_cost !== null);
    const part = r.lines.some((l) => l.ordered > 0);

    const change = { label: 'Change', icon: Pencil, href: route('purchasing.requisitions.edit', r.id) };
    let next = null;
    if (may.change) next = { text: r.state === 'draft' ? 'send it, so somebody can say yes.' : 'change what was wrong and send it again.', main: r.state === 'draft' ? { label: 'Send', icon: Send, onClick: () => go('send') } : change, others: r.state === 'draft' ? [change] : [] };
    else if (may.order && can('inventory.reorder.index')) next = { text: 'order these parts. They are on What to order.', main: { label: 'Order these', icon: ShoppingCart, href: route('inventory.reorder.index', { branch_id: r.branch_id }) } };
    else if (may.take_back) next = { text: `wait for ${waitsFor ?? 'somebody who may approve'}. You get a message.`, others: [{ label: 'Take back', icon: Undo2, onClick: () => go('take-back') }] };

    return (
        <ModuleLayout navConfig={navConfig} title={r.number} breadcrumbs={[{ label: 'Buy', href: route('modules.show', 'purchasing') }, { label: 'Purchase Requisitions', href: route('purchasing.requisitions.index') }, { label: r.number }]}>
            <Head title={r.number} />
            <div className="space-y-5">
                {r.state === 'not_approved' && <p className="rounded-xl border border-red-200 bg-red-50 p-4 text-base text-red-800"><strong>Not approved{r.decided_by && ` by ${r.decided_by}`}.</strong> {r.answer}</p>}
                {question && <section className="rounded-xl border border-orange-200 bg-orange-50 p-5"><h2 className="mb-2">This waits for your yes</h2><ApprovalList items={[question]} /></section>}
                {next && <NextStep main={next.main} others={next.others}>{next.text}</NextStep>}

                <section className="rounded-xl border border-slate-200 bg-white p-6">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div className="space-y-1 text-base text-slate-700">
                            <div className="flex flex-wrap items-center gap-2.5"><h1 className="font-mono text-2xl font-semibold text-slate-900">{r.number}</h1><StatusBadge status={r.state} />{r.urgent && <StatusBadge status="overdue" label="urgent" />}</div>
                            <p>Asked by <EntityLink type="user" id={r.by_id} label={r.by} /> for <EntityLink type="branch" id={r.branch_id} label={r.branch} /> on {day(r.made_at)}{r.needed_by && `, needed by ${day(r.needed_by)}`}</p>
                            {r.purpose && <p>For: {r.purpose}</p>}
                            {r.decided_at && r.state !== 'not_approved' && <p>{r.decided_by ? `Approved by ${r.decided_by}` : 'No approval was needed'}, {day(r.decided_at)}</p>}
                            {r.rest_not_wanted && <p>The rest was not wanted any more.</p>}
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {can('purchasing.requisitions.print') && <PrintButton href={route('purchasing.requisitions.print', r.id)} label="Print" />}
                            {may.cancel && can('purchasing.requisitions.cancel') && <button type="button" onClick={() => setAsking(true)} className="inline-flex min-h-11 items-center gap-2 rounded-lg px-3 text-base font-medium text-red-700 hover:bg-red-50"><XCircle className="h-5 w-5" /> {part ? 'Cancel the rest' : 'Cancel'}</button>}
                        </div>
                    </div>
                </section>

                <section className="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                    <table className="w-full text-base">
                        <thead><tr className="border-b border-slate-200 text-left"><th className="px-6 py-3">Part</th><th className="px-3 py-3 text-right">Asked</th><th className="px-3 py-3 text-right">Ordered</th><th className="px-3 py-3 text-right">Received</th><th className="px-3 py-3">Order</th>{cost && <th className="px-6 py-3 text-right">About</th>}</tr></thead>
                        <tbody className="divide-y divide-slate-200">
                            {r.lines.map((l) => (
                                <tr key={l.id}>
                                    <td className="px-6 py-3"><EntityLink type="part" id={l.part_id} label={l.part_number} mono className="font-semibold" /><span className="block text-sm text-slate-700">{l.description}</span></td>
                                    <td className="px-3 py-3 text-right tabular-nums">{l.qty}</td>
                                    <td className="px-3 py-3 text-right tabular-nums">{l.ordered}</td>
                                    <td className="px-3 py-3 text-right tabular-nums">{l.received}</td>
                                    <td className="px-3 py-3">{l.orders.length === 0 ? <span className="text-slate-500">—</span> : l.orders.map((o) => (
                                        <span key={o.id} className="flex flex-wrap items-center gap-2">{can('purchasing.orders.show') ? <EntityLink type="purchase_order" id={o.id} label={o.number} mono /> : <span className="font-mono">{o.number}</span>}<StatusBadge status={o.status} label={o.status === 'draft' ? 'not placed yet' : undefined} />{o.expected && ['submitted', 'confirmed', 'partial'].includes(o.status) && <span className="text-sm text-slate-700">expected {day(o.expected)}</span>}</span>))}</td>
                                    {cost && <td className="px-6 py-3 text-right tabular-nums">{l.estimated_cost === null ? <span className="text-sm text-amber-900">cost not known</span> : <MoneyDisplay amount={l.estimated_cost * l.qty} />}</td>}
                                </tr>
                            ))}
                        </tbody>
                        {cost && r.estimated_total !== null && <tfoot><tr className="border-t-2 border-slate-200"><td colSpan={5} className="px-6 py-3 text-right font-semibold">About, before VAT</td><td className="px-6 py-3 text-right font-bold tabular-nums"><MoneyDisplay amount={r.estimated_total} /></td></tr></tfoot>}
                    </table>
                </section>
            </div>
            <ConfirmDialog open={asking} title={part ? `Cancel the rest of ${r.number}?` : `Cancel ${r.number}?`} message={part ? 'What is not ordered yet will not be ordered. What is on order still comes.' : 'Nobody will order these parts.'} destructive confirmLabel={part ? 'Cancel the rest' : 'Cancel requisition'} cancelLabel="Keep it" onConfirm={() => go('cancel')} onCancel={() => setAsking(false)} />
        </ModuleLayout>
    );
}
