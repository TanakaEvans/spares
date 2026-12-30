import { Head } from '@inertiajs/react';
import { Barcode, FileSpreadsheet } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/purchasing';
import EntityLink from '@/Components/EntityLink';
import MoneyDisplay from '@/Components/MoneyDisplay';
import NextStep from '@/Components/NextStep';
import { useCan } from '@/lib/can';
import RelatedLinks from '@/Components/RelatedLinks';
import StatusBadge from '@/Components/StatusBadge';
import FindRows from '@/Components/FindRows';

// Goods received note detail (Module 3.3) — what arrived, where it was binned,
// and its place in the procure-to-pay chain: PO → GRN → invoice → payment.
export default function GrnShow({ grn }) {
    const trace = [
        { type: 'purchase_order', id: grn.po_id, label: grn.po_number ?? 'Order to supplier' },
        { type: 'grn', current: true, label: grn.grn_number },
        ...(grn.invoices.length > 0
            ? grn.invoices.map((i) => ({ type: 'supplier_invoice', id: i.id, label: i.supplier_ref }))
            : [{ type: 'supplier_invoice', pending: true, label: 'Supplier invoice' }]),
        ...(grn.payments.length > 0
            ? grn.payments.map((p) => ({ type: 'payment', id: p.id, label: p.payment_number }))
            : [{ type: 'payment', pending: true, label: 'Payment' }]),
    ];

    const groups = [
        { title: 'Supplier', items: [{ type: 'supplier', id: grn.supplier_id, label: grn.supplier }] },
        { title: 'Parts', items: grn.lines.map((l) => ({ type: 'part', id: l.part_id, label: l.part_number, mono: true })) },
        { title: 'Journal', items: grn.gl_journal_id ? [{ type: 'journal', id: grn.gl_journal_id, label: grn.journal_number ?? `Journal #${grn.gl_journal_id}`, mono: true }] : [] },
        { title: 'Branch', items: [{ type: 'branch', id: grn.branch_id, label: grn.branch }] },
        { title: 'Received by', items: grn.received_by ? [{ type: 'user', id: grn.received_by_id, label: grn.received_by }] : [] },
        { title: 'Shelves', items: grn.lines.filter((l) => l.bin).map((l) => ({ type: 'bin', id: l.bin_id, label: l.bin, mono: true })) },
    ];

    const { can } = useCan();
    const received = grn.lines.some((l) => l.qty_accepted > 0) && can('inventory.labels.index');
    const needsInvoice = grn.can_invoice && !grn.invoices.some((i) => i.status === 'disputed') && can('purchasing.invoices.create');
    // An invoice that does not match must be checked before anything else is entered.
    const mismatch = grn.invoices.find((i) => i.status === 'disputed');
    const checkIt = mismatch && can('purchasing.invoices.show');
    const labels = received ? { label: 'Print labels', icon: Barcode, href: route('inventory.labels.index', { grn: grn.id }) } : null;
    const rejected = grn.lines.reduce((n, l) => n + l.qty_rejected, 0);

    return (
        <ModuleLayout
            navConfig={navConfig}
            title={grn.grn_number}
            breadcrumbs={[
                { label: 'Purchasing', href: route('modules.show', 'purchasing') },
                { label: 'Receive goods', href: route('purchasing.grns.index') },
                { label: grn.grn_number },
            ]}
        >
            <Head title={grn.grn_number} />

            <div className="space-y-5">
                <NextStep
                    done={!needsInvoice && !received && !checkIt}
                    main={checkIt ? { label: 'Check the invoice', icon: FileSpreadsheet, href: route('purchasing.invoices.show', mismatch.id) } : needsInvoice ? { label: 'Enter supplier invoice', icon: FileSpreadsheet, href: route('purchasing.invoices.create', grn.id) } : labels}
                    others={(needsInvoice || checkIt) && labels ? [labels] : []}
                >
                    {checkIt && <>invoice {mismatch.supplier_ref} does not match the goods. Check it before it is paid.</>}
                    {!checkIt && received && <>print labels and put the parts on the shelf.{needsInvoice && <> When the supplier&apos;s invoice comes, enter it.</>}</>}
                    {!checkIt && !received && needsInvoice && 'enter the supplier\'s invoice.'}
                </NextStep>
                <div className="bg-white rounded-xl shadow-sm border border-slate-100 p-6">
                    <div className="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <div className="flex items-center gap-2.5 flex-wrap">
                                <h1 className="font-mono text-2xl font-semibold text-slate-900">{grn.grn_number}</h1>
                                <StatusBadge status={grn.status} />
                            </div>
                            <p className="text-sm text-slate-500 mt-1 flex flex-wrap items-center gap-x-1.5">
                                <EntityLink type="supplier" id={grn.supplier_id} label={grn.supplier} className="font-medium" />
                                <span>· against</span>
                                <EntityLink type="purchase_order" id={grn.po_id} label={grn.po_number} mono />
                                <span>· into</span>
                                <EntityLink type="branch" id={grn.branch_id} label={grn.branch} />
                                <span>· received {grn.received_date}</span>
                                {grn.received_by && (
                                    <>
                                        <span>by</span>
                                        <EntityLink type="user" id={grn.received_by_id} label={grn.received_by} />
                                    </>
                                )}
                            </p>
                        </div>
                    </div>

                    <dl className="mt-4 grid grid-cols-2 sm:grid-cols-4 gap-4 border-t border-slate-100 pt-4 text-sm">
                        <div>
                            <dt className="text-xs text-slate-600">Value received</dt>
                            <dd className="text-lg font-bold tabular-nums text-slate-800"><MoneyDisplay amount={grn.accepted_value} /></dd>
                        </div>
                        <div>
                            <dt className="text-xs text-slate-600">Rejected units</dt>
                            <dd className={`text-lg font-bold tabular-nums ${rejected > 0 ? 'text-red-600' : 'text-slate-800'}`}>{rejected}</dd>
                        </div>
                        <div>
                            <dt className="text-xs text-slate-600">Delivery note</dt>
                            <dd className="text-lg font-bold font-mono text-slate-800">{grn.delivery_note_number ?? '—'}</dd>
                        </div>
                        <div>
                            <dt className="text-xs text-slate-600">Saved at</dt>
                            <dd className="text-sm font-semibold text-slate-800 mt-1">{grn.posted_at ?? 'Not saved'}</dd>
                        </div>
                    </dl>
                    {grn.notes && <p className="mt-3 text-sm text-slate-600 whitespace-pre-line">{grn.notes}</p>}
                </div>

                <div className="bg-white rounded-xl shadow-sm border border-slate-100 overflow-x-auto">
                    <FindRows><table className="w-full text-sm">
                        <thead>
                            <tr className="text-left text-xs text-slate-600 border-b border-slate-100">
                                <th className="px-6 py-3">Part</th>
                                <th className="px-3 py-3">Description</th>
                                <th className="px-3 py-3 text-right">Arrived</th>
                                <th className="px-3 py-3 text-right">Rejected</th>
                                <th className="px-3 py-3 text-right">Into stock</th>
                                <th className="px-3 py-3">Shelf</th>
                                <th className="px-3 py-3 text-right">Unit Cost</th>
                                <th className="px-6 py-3 text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-50">
                            {grn.lines.map((l) => (
                                <tr key={l.id}>
                                    <td className="px-6 py-2.5">
                                        <EntityLink type="part" id={l.part_id} label={l.part_number} mono className="font-semibold" />
                                    </td>
                                    <td className="px-3 py-2.5 text-slate-600">{l.description}</td>
                                    <td className="px-3 py-2.5 text-right tabular-nums">{l.qty_received}{l.buy_unit && <span className="block text-xs text-slate-600">{l.buy_unit} of {l.buy_factor}</span>}</td>
                                    <td className="px-3 py-2.5 text-right tabular-nums">
                                        {l.qty_rejected > 0 ? (
                                            <span className="text-red-600" title={l.rejection_reason ?? undefined}>
                                                {l.qty_rejected}
                                                {l.rejection_reason && <span className="block text-xs text-slate-600 font-normal">{l.rejection_reason}</span>}
                                            </span>
                                        ) : <span className="text-slate-500">—</span>}
                                    </td>
                                    <td className="px-3 py-2.5 text-right font-medium tabular-nums text-green-700">{l.qty_accepted}</td>
                                    <td className="px-3 py-2.5"><EntityLink type="bin" id={l.bin_id} label={l.bin ?? '—'} mono muted /></td>
                                    <td className="px-3 py-2.5 text-right tabular-nums"><MoneyDisplay amount={l.unit_cost} /></td>
                                    <td className="px-6 py-2.5 text-right tabular-nums"><MoneyDisplay amount={l.line_total} /></td>
                                </tr>
                            ))}
                        </tbody>
                        <tfoot>
                            <tr className="border-t-2 border-slate-200">
                                <td colSpan={7} className="px-6 py-3 text-right font-semibold text-slate-700">Value received (excl. VAT)</td>
                                <td className="px-6 py-3 text-right font-bold text-lg tabular-nums"><MoneyDisplay amount={grn.accepted_value} /></td>
                            </tr>
                        </tfoot>
                    </table></FindRows>
                </div>

                {grn.invoices.length > 0 && (
                    <div className="bg-white rounded-xl shadow-sm border border-slate-100 p-5">
                        <h2 className="text-base font-semibold text-slate-900 mb-3">Supplier invoices</h2>
                        <ul className="divide-y divide-slate-50 text-sm">
                            {grn.invoices.map((i) => (
                                <li key={i.id} className="py-2 flex items-center gap-3">
                                    <EntityLink type="supplier_invoice" id={i.id} label={i.supplier_ref} mono className="font-semibold" />
                                    <span className="text-slate-600">{i.invoice_date}</span>
                                    <StatusBadge status={i.status} />
                                    <span className="ml-auto tabular-nums"><MoneyDisplay amount={i.total} /></span>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}

                <RelatedLinks trace={trace} groups={groups} />
            </div>
        </ModuleLayout>
    );
}
