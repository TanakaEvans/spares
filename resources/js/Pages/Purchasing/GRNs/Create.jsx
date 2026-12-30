import { today } from '@/lib/local';
import { VatOnly } from '@/lib/can';
import { useMemo, useState } from 'react';
import { Head, useForm } from '@inertiajs/react';
import { PackageCheck, TriangleAlert } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/purchasing';
import UnsavedChanges from '@/Components/UnsavedChanges';
import FormField from '@/Components/FormField';
import MoneyDisplay from '@/Components/MoneyDisplay';
import EntityLink from '@/Components/EntityLink';
import Select from '@/Components/Select';
import FindRows from '@/Components/FindRows';


// The receiving screen (Module 3.3): count what arrived, reject damage,
// assign bins, POST — stock, AVCO and GL update in one atomic posting.
export default function GrnCreate({ order, bins, tolerancePct, vatRate, canApproveOver, canInvoice }) {
    const { data, setData, post, transform, processing, errors, isDirty } = useForm({
        delivery_note_number: '',
        notes: '',
        over_receipt_approved: false,
        supervisor_username: '',
        supervisor_password: '',
        lines: order.lines.map((l) => ({
            po_line_id: l.po_line_id,
            qty_received: l.qty_outstanding,
            qty_rejected: 0,
            rejection_reason: '',
            bin_location_id: l.suggested_bin_id ?? '',
        })),
    });
    const [withInvoice, setWithInvoice] = useState(false);
    const [invoice, setInvoice] = useState({ supplier_ref: '', invoice_date: today(), subtotal: '', vat_amount: '' });
    const limit = 1 + tolerancePct / 100;

    const input = 'w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm';

    function setLine(i, field, value) {
        setData('lines', data.lines.map((l, idx) => (idx === i ? { ...l, [field]: value } : l)));
    }

    const totals = useMemo(() => {
        // Kept = arrived less rejected: only that goes into stock and is paid for.
        let arrived = 0; let qty = 0; let value = 0; let overReceipt = false; let tooMany = null; let noReason = null;
        data.lines.forEach((l, i) => {
            const meta = order.lines[i];
            const came = Number(l.qty_received) || 0;
            const rejected = Number(l.qty_rejected) || 0;
            const q = Math.max(0, came - rejected);
            if (rejected > came) tooMany ??= meta.part_number;
            if (rejected > 0 && !l.rejection_reason.trim()) noReason ??= meta.part_number;
            arrived += came;
            qty += q;
            value += q * meta.unit_cost;
            if (meta.qty_already_received + q > meta.qty_ordered * limit) overReceipt = true;
        });
        return { arrived, qty: Math.round(qty * 100) / 100, value: value.toFixed(2), overReceipt, tooMany, noReason };
    }, [data.lines, order.lines, limit]);

    // The invoice starts from what was counted; the user only changes what differs.
    const subtotal = invoice.subtotal === '' ? totals.value : invoice.subtotal;
    const vat = invoice.vat_amount === '' ? (Number(subtotal) * vatRate / 100).toFixed(2) : invoice.vat_amount;
    const differs = Math.abs(Number(subtotal) - Number(totals.value)) > 0.005;

    const blocked = totals.arrived <= 0 ? 'Type how many arrived first'
        : totals.tooMany ? `${totals.tooMany}: more rejected than arrived`
        : totals.noReason ? `Say why ${totals.noReason} is rejected`
        : withInvoice && !invoice.supplier_ref ? "Type the supplier's invoice number"
            : totals.overReceipt && canApproveOver && !data.over_receipt_approved ? 'Tick to accept the extra goods'
                : totals.overReceipt && !canApproveOver && (!data.supervisor_username || !data.supervisor_password) ? 'A supervisor must sign in to accept the extra goods'
                    : null;

    function submit() {
        transform((d) => ({
            ...d,
            over_receipt_approved: totals.overReceipt && (canApproveOver ? d.over_receipt_approved : true),
            invoice: withInvoice ? { supplier_ref: invoice.supplier_ref, invoice_date: invoice.invoice_date, subtotal, vat_amount: vat } : null,
        }));
        post(route('purchasing.grns.store', order.id), { onError: () => { setData('supervisor_password', ''); window.scrollTo({ top: 0, behavior: 'smooth' }); } });
    }

    return (
        <ModuleLayout
            navConfig={navConfig}
            title={`Receive ${order.po_number}`}
            breadcrumbs={[
                { label: 'Purchasing', href: route('modules.show', 'purchasing') },
                { label: 'Receive goods', href: route('purchasing.grns.index') },
                { label: order.po_number },
            ]}
        >
            <Head title={`Receive ${order.po_number}`} />

            <UnsavedChanges when={isDirty && !processing} />
            <div className="max-w-5xl space-y-6">
                {Object.keys(errors).length > 0 && (
                    <div role="alert" className="rounded-xl bg-red-50 border border-red-200 px-5 py-3.5 text-sm text-red-700">
                        {Object.values(errors).map((e, i) => <div key={i}>{e}</div>)}
                    </div>
                )}
                <div className="bg-white rounded-xl shadow-sm border border-slate-100 p-6">
                    <h1 className="text-xl font-semibold text-slate-900">
                        Receiving against <EntityLink type="purchase_order" id={order.id} label={order.po_number} mono />
                        {' — '}
                        <EntityLink type="supplier" id={order.supplier_id} label={order.supplier} />
                    </h1>
                    <p className="text-sm text-slate-500 mt-1">
                        Count what arrived and change any number that is different. Arrived is everything on the truck. Broken or wrong items also go under Rejected: they do not go into stock and stay open on the order.
                    </p>
                    <div className="mt-4 grid grid-cols-1 md:grid-cols-2 gap-4">
                        <FormField label="Supplier delivery note no" htmlFor="grn-dn" error={errors.delivery_note_number}>
                            <input id="grn-dn" value={data.delivery_note_number} onChange={(e) => setData('delivery_note_number', e.target.value)} className={input} />
                        </FormField>
                        <FormField label="Notes" htmlFor="grn-notes" error={errors.notes}>
                            <input id="grn-notes" value={data.notes} onChange={(e) => setData('notes', e.target.value)} className={input} />
                        </FormField>
                    </div>
                </div>

                <div className="bg-white rounded-xl shadow-sm border border-slate-100 overflow-x-auto">
                    <FindRows><table className="w-full text-sm">
                        <thead>
                            <tr className="text-left text-xs text-slate-600 border-b border-slate-100">
                                <th className="px-6 py-3">Part</th>
                                <th className="px-3 py-3 text-right">Ordered</th>
                                <th className="px-3 py-3 text-right">Already in</th>
                                <th className="px-3 py-3 text-right w-28">Arrived</th>
                                <th className="px-3 py-3 text-right w-24">Rejected</th>
                                <th className="px-3 py-3 w-40">Why rejected</th>
                                <th className="px-6 py-3 w-36">Shelf</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-50">
                            {order.lines.map((meta, i) => {
                                const line = data.lines[i];
                                const over = meta.qty_already_received + Math.max(0, (Number(line.qty_received) || 0) - (Number(line.qty_rejected) || 0)) > meta.qty_ordered * limit;
                                return (
                                    <tr key={meta.po_line_id} className={over ? 'bg-amber-50/60' : ''}>
                                        <td className="px-6 py-2.5">
                                            <EntityLink type="part" id={meta.part_id} label={meta.part_number} mono className="font-semibold" />
                                            <span className="block text-xs text-slate-600">{meta.description}</span>
                                        </td>
                                        <td className="px-3 py-2.5 text-right tabular-nums">{meta.qty_ordered}{meta.buy_unit && <span className="block text-xs text-slate-600">{meta.buy_unit} of {meta.buy_factor}</span>}</td>
                                        <td className="px-3 py-2.5 text-right tabular-nums text-slate-600">{meta.qty_already_received}</td>
                                        <td className="px-3 py-2.5">
                                            <input
                                                type="number" step="0.01" min="0" value={line.qty_received}
                                                aria-label={`Quantity received for ${meta.part_number}`}
                                                onChange={(e) => setLine(i, 'qty_received', e.target.value)}
                                                className={`${input} text-right tabular-nums ${over ? 'border-amber-400' : ''}`}
                                            />
                                        </td>
                                        <td className="px-3 py-2.5">
                                            <input
                                                type="number" step="0.01" min="0" value={line.qty_rejected}
                                                aria-label={`Quantity rejected for ${meta.part_number}`}
                                                onChange={(e) => setLine(i, 'qty_rejected', e.target.value)}
                                                className={`${input} text-right tabular-nums`}
                                            />
                                        </td>
                                        <td className="px-3 py-2.5">
                                            <input
                                                value={line.rejection_reason}
                                                aria-label={`Rejection reason for ${meta.part_number}`}
                                                onChange={(e) => setLine(i, 'rejection_reason', e.target.value)}
                                                disabled={!Number(line.qty_rejected)}
                                                placeholder={Number(line.qty_rejected) ? 'required' : '—'}
                                                className={`${input} disabled:bg-slate-50`}
                                            />
                                        </td>
                                        <td className="px-6 py-2.5">
                                            <Select
                                                value={line.bin_location_id}
                                                aria-label={`Shelf for ${meta.part_number}`}
                                                onChange={(e) => setLine(i, 'bin_location_id', e.target.value)}
                                                className={input}
                                            >
                                                <option value="">— shelf —</option>
                                                {bins.map((b) => <option key={b.id} value={b.id}>{b.code}</option>)}
                                            </Select>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table></FindRows>
                </div>

                {totals.overReceipt && (
                    <div className="rounded-xl border border-amber-300 bg-amber-50 px-5 py-4 text-sm text-amber-900">
                        <p className="flex items-center gap-3 font-semibold"><TriangleAlert className="h-5 w-5 shrink-0" />More arrived than was ordered.</p>
                        {canApproveOver ? (
                            <label className="mt-3 flex items-center gap-3">
                                <input type="checkbox" checked={data.over_receipt_approved} onChange={(e) => setData('over_receipt_approved', e.target.checked)} className="h-5 w-5 rounded border-amber-500 text-orange-700" />
                                Accept the extra goods. We will pay for them.
                            </label>
                        ) : (
                            <div className="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <p className="sm:col-span-2">Correct the number, or ask a supervisor to sign in here to accept the extra goods.</p>
                                <FormField label="Supervisor's username" htmlFor="sup-user"><input id="sup-user" autoComplete="off" value={data.supervisor_username} onChange={(e) => setData('supervisor_username', e.target.value)} className={input} /></FormField>
                                <FormField label="Supervisor's password" htmlFor="sup-pass" error={errors.supervisor}><input id="sup-pass" type="password" autoComplete="new-password" value={data.supervisor_password} onChange={(e) => setData('supervisor_password', e.target.value)} className={input} /></FormField>
                            </div>
                        )}
                    </div>
                )}

                {canInvoice && (
                    <div className="rounded-xl border border-slate-200 bg-white px-5 py-4">
                        <label className="flex items-center gap-3 text-base font-medium text-slate-800">
                            <input type="checkbox" checked={withInvoice} onChange={(e) => setWithInvoice(e.target.checked)} className="h-5 w-5 rounded border-slate-400 text-orange-700" />
                            The supplier&apos;s invoice came with the goods
                        </label>
                        {withInvoice && (
                            <div className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                <FormField label="Invoice number" htmlFor="ri-ref" required error={errors['invoice.supplier_ref']}><input id="ri-ref" autoFocus value={invoice.supplier_ref} onChange={(e) => setInvoice({ ...invoice, supplier_ref: e.target.value })} className={input} /></FormField>
                                <FormField label="Invoice date" htmlFor="ri-date" required error={errors['invoice.invoice_date']}><input id="ri-date" type="date" max={today()} value={invoice.invoice_date} onChange={(e) => setInvoice({ ...invoice, invoice_date: e.target.value })} className={input} /></FormField>
                                <FormField label={vatRate > 0 ? 'Total before VAT' : 'Total on the invoice'} htmlFor="ri-sub" required error={errors['invoice.subtotal']}><input id="ri-sub" type="number" step="0.01" min="0" value={subtotal} onChange={(e) => setInvoice({ ...invoice, subtotal: e.target.value })} className={`${input} text-right tabular-nums`} /></FormField>
                                <VatOnly><FormField label="VAT" htmlFor="ri-vat" required error={errors['invoice.vat_amount']}><input id="ri-vat" type="number" step="0.01" min="0" value={vat} onChange={(e) => setInvoice({ ...invoice, vat_amount: e.target.value })} className={`${input} text-right tabular-nums`} /></FormField></VatOnly>
                                {differs && <p className="text-sm text-amber-800 sm:col-span-2 lg:col-span-4">The invoice is <MoneyDisplay amount={Math.abs(Number(subtotal) - Number(totals.value))} /> different from the goods counted above. A big difference is kept for someone to check before it is paid.</p>}
                            </div>
                        )}
                    </div>
                )}

                {blocked && <p className="text-right text-sm font-medium text-amber-800">{blocked}.</p>}
                <div className="flex items-center justify-between gap-4">
                    <p className="text-sm text-slate-600">
                        <strong className="tabular-nums">{totals.qty}</strong> items into stock, worth <strong className="tabular-nums"><MoneyDisplay amount={totals.value} /></strong>
                    </p>
                    <button
                        onClick={submit}
                        disabled={processing || !!blocked}
                        title={blocked ?? undefined}
                        className="inline-flex items-center gap-2 min-h-12 rounded-lg bg-orange-700 px-6 py-3 text-base font-medium text-white hover:bg-orange-800 disabled:opacity-40 disabled:cursor-not-allowed"
                    >
                        <PackageCheck className="w-4 h-4" />
                        {processing ? 'Saving…' : 'Receive goods'}
                    </button>
                </div>
            </div>
        </ModuleLayout>
    );
}
