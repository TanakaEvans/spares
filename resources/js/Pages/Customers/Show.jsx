import { place } from '@/lib/local';
import { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Pencil, PauseCircle, PlayCircle, Receipt, Undo2, Download, Globe } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/sales';
import MoneyDisplay from '@/Components/MoneyDisplay';
import StatusBadge from '@/Components/StatusBadge';
import PrintButton from '@/Components/PrintButton';
import SendButton from '@/Components/SendButton';
import EntityLink from '@/Components/EntityLink';
import { useCan } from '@/lib/can';
import RelatedLinks from '@/Components/RelatedLinks';
import ConfirmDialog from '@/Components/ConfirmDialog';
import FindRows from '@/Components/FindRows';

function Stat({ label, children }) {
    return (
        <div className="rounded-xl border border-slate-100 bg-white p-4">
            <div className="text-xs text-slate-600">{label}</div>
            <div className="mt-1 text-lg font-semibold text-slate-800">{children}</div>
        </div>
    );
}

export default function CustomerShow({ customer, documents, related = {}, promise }) {
    const { can } = useCan();
    const [holdOpen, setHoldOpen] = useState(false);
    const [forgetOpen, setForgetOpen] = useState(false);
    const rel = { vehicles: [], jobs: [], receipts: [], laybys: [], delivery_notes: [], comms_count: 0, ...related };
    const holdForm = useForm({ on_hold: !customer.on_hold, hold_reason: '' });

    function submitHold(e) {
        e.preventDefault();
        holdForm.post(route('customers.hold', customer.id), { onSuccess: () => setHoldOpen(false) });
    }

    const overLimit = customer.available_credit < 0;

    return (
        <ModuleLayout
            navConfig={navConfig}
            title={customer.name}
            breadcrumbs={[
                { label: 'Customers', href: route('modules.show', 'customers') },
                { label: 'Customer Profiles', href: route('customers.index') },
                { label: customer.name },
            ]}
        >
            <Head title={customer.name} />

            <div className="space-y-6 max-w-5xl">
                <div className="flex flex-wrap items-start gap-4">
                    <div className="min-w-72 flex-1">
                        <div className="flex items-center gap-3">
                            <h1 className="text-xl font-semibold text-slate-900">{customer.name}</h1>
                            <span className="font-mono text-sm text-slate-600">{customer.customer_number}</span>
                            {customer.on_hold && <StatusBadge status="on_hold" />}
                            {customer.is_walk_in && <span className="text-xs text-slate-600">walk-in</span>}
                        </div>
                        <p className="mt-1 text-sm text-slate-500 capitalize">
                            {customer.type}
                            {customer.trading_name && ` · trading as ${customer.trading_name}`}
                            {customer.phone && ` · ${customer.phone}`}
                            {customer.city && ` · ${customer.city}`}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {!customer.is_walk_in && (
                            <><PrintButton href={route('customers.statement', customer.id)} label="Statement" /><SendButton kind="statement" id={customer.id} label="Send statement" /></>
                        )}
                        {!customer.is_walk_in && (
                            <a
                                href={route('customers.statement.csv', customer.id)}
                                className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            >
                                <Download className="w-4 h-4" />
                                Statement CSV
                            </a>
                        )}
                        {!customer.is_walk_in && (
                            <button
                                onClick={() => { holdForm.setData('on_hold', !customer.on_hold); setHoldOpen(true); }}
                                className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            >
                                {customer.on_hold ? <PlayCircle className="w-4 h-4" /> : <PauseCircle className="w-4 h-4" />}
                                {customer.on_hold ? 'Release hold' : 'Place on hold'}
                            </button>
                        )}
                        {!customer.is_walk_in && customer.is_active && can('sales.online-orders.people.store') && <Link href={route('sales.online-orders.index', { give: customer.id })} className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50"><Globe className="w-4 h-4" />Online orders</Link>}
                        <Link
                            href={route('customers.edit', customer.id)}
                            className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        >
                            <Pencil className="w-4 h-4" />
                            Edit
                        </Link>
                    </div>
                </div>

                {promise && <p className="rounded-lg border border-slate-300 bg-white px-4 py-3 text-base text-slate-800">Promised to pay <MoneyDisplay amount={promise.amount} className="font-semibold" /> on {new Date(promise.promised_for).toLocaleDateString(place(), { day: 'numeric', month: 'short', year: 'numeric' })}.</p>}

                {customer.on_hold && customer.hold_reason && (
                    <div className="rounded-lg border border-yellow-200 bg-yellow-50 px-4 py-3 text-sm text-yellow-800">
                        On credit hold — {customer.hold_reason}. Account sales are blocked; cash and card still work.
                    </div>
                )}

                <div className="grid grid-cols-2 md:grid-cols-4 gap-3">
                    <Stat label="Account balance"><MoneyDisplay amount={customer.ar_balance} /></Stat>
                    <Stat label="Credit limit"><MoneyDisplay amount={customer.credit_limit} />{customer.limit_asked !== null && <span className="block text-base font-normal text-amber-900"><MoneyDisplay amount={customer.limit_asked} /> waits for approval</span>}</Stat>
                    <Stat label="Available credit">
                        <span className={overLimit ? 'text-red-600' : 'text-emerald-600'}>
                            <MoneyDisplay amount={customer.available_credit} />
                        </span>
                    </Stat>
                    <Stat label="Terms">{customer.payment_terms_days} days</Stat>
                </div>

                <div className="grid grid-cols-1 md:grid-cols-2 gap-3 text-sm">
                    <div className="rounded-xl border border-slate-100 bg-white p-4">
                        <div className="text-xs text-slate-600 mb-2">Pricing</div>
                        <dl className="space-y-1 text-slate-600">
                            <div className="flex justify-between"><dt className="text-slate-600">Group</dt><dd>{customer.group ? <Link href={route('customers.groups.index')} className="text-slate-600 hover:text-orange-600 hover:underline underline-offset-2 decoration-orange-300">{customer.group}</Link> : '—'}</dd></div>
                            <div className="flex justify-between"><dt className="text-slate-600">Effective price list</dt><dd><EntityLink type="price_list" id={customer.effective_price_list_id} label={customer.effective_price_list ?? '—'} /></dd></div>
                            <div className="flex justify-between"><dt className="text-slate-600">VAT number</dt><dd>{customer.vat_number ?? '—'}</dd></div>
                            {customer.tin && <div className="flex justify-between"><dt className="text-slate-600">TIN</dt><dd>{customer.tin}</dd></div>}
                        </dl>
                    </div>
                    <div className="rounded-xl border border-slate-100 bg-white p-4">
                        <div className="text-xs text-slate-600 mb-2">Contact</div>
                        <dl className="space-y-1 text-slate-600">
                            <div className="flex justify-between"><dt className="text-slate-600">Email</dt><dd>{customer.email ?? '—'}</dd></div>
                            <div className="flex justify-between"><dt className="text-slate-600">Address</dt><dd className="text-right">{customer.address ?? '—'}</dd></div>
                        </dl>
                    </div>
                </div>

                <div className="rounded-xl border border-slate-100 bg-white overflow-hidden">
                    <div className="flex items-center justify-between px-4 py-3 border-b border-slate-100">
                        <h2 className="text-base font-semibold text-slate-900">Account activity</h2>
                        {can('sales.pos') && <Link href={route('sales.pos')} className="text-sm font-medium text-orange-600 hover:text-orange-700">New sale →</Link>}
                    </div>
                    {documents.length === 0 ? (
                        <p className="px-4 py-8 text-center text-sm text-slate-600">No invoices or returns yet.</p>
                    ) : (
                        <FindRows><table className="w-full text-sm">
                            <thead>
                                <tr className="text-left text-xs text-slate-600 border-b border-slate-50">
                                    <th className="px-4 py-2">Document</th>
                                    <th className="px-4 py-2">Date</th>
                                    <th className="px-4 py-2 text-right">Amount</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-50">
                                {documents.map((d) => {
                                    const isCredit = d.document_type === 'credit_note';
                                    return (
                                        <tr key={`${d.document_type}-${d.id}`} className="hover:bg-slate-50">
                                            <td className="px-4 py-2.5">
                                                <span className="inline-flex items-center gap-2">
                                                    {isCredit ? <Undo2 className="w-3.5 h-3.5 text-slate-600" /> : <Receipt className="w-3.5 h-3.5 text-slate-600" />}
                                                    <EntityLink type={isCredit ? 'credit_note' : 'invoice'} id={d.id} label={d.document_number} mono className="font-semibold" />
                                                </span>
                                            </td>
                                            <td className="px-4 py-2.5 tabular-nums text-slate-500">{d.document_date}</td>
                                            <td className="px-4 py-2.5 text-right tabular-nums">
                                                <span className={isCredit ? 'text-red-600' : 'text-slate-700'}>
                                                    {isCredit ? '−' : ''}<MoneyDisplay amount={d.total_incl} />
                                                </span>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table></FindRows>
                    )}
                </div>

                <RelatedLinks
                    groups={[
                        { title: 'Cars', items: rel.vehicles.map((v) => ({ type: 'vehicle', id: v.id, label: v.label })) },
                        { title: 'Job cards', items: rel.jobs.map((j) => ({ type: 'job', id: j.id, label: j.label, mono: true })) },
                        { title: 'Money received', items: rel.receipts.map((r) => ({ type: 'receipt', id: r.id, label: `${r.label} · ${Number(r.amount).toFixed(2)}`, mono: true })) },
                        { title: 'Lay-bys', items: rel.laybys.map((l) => ({ type: 'layby', id: l.id, label: l.label, mono: true })) },
                        { title: 'Delivery notes', items: rel.delivery_notes.map((d) => ({ type: 'delivery_note', id: d.id, label: d.label, mono: true })) },
                        { title: 'Pricing', items: [
                            ...(customer.effective_price_list_id ? [{ type: 'price_list', id: customer.effective_price_list_id, label: customer.effective_price_list }] : []),
                        ] },
                    ]}
                />

                {!customer.is_walk_in && (
                    <div className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                        <a href={route('customers.statement', customer.id)} target="_blank" rel="noreferrer" className="font-medium text-orange-600 hover:text-orange-700">Statement (PDF) ↗</a>
                        <Link href={route('customers.comms.index')} className="font-medium text-orange-600 hover:text-orange-700">Comms log{rel.comms_count > 0 ? ` (${rel.comms_count})` : ''} →</Link>
                        <Link href={route('finance.receipts.index')} className="font-medium text-orange-600 hover:text-orange-700">Take a payment →</Link>
                    </div>
                )}
            </div>

            {holdOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true">
                    <div className="absolute inset-0 bg-slate-900/50" onClick={() => setHoldOpen(false)} />
                    <form onSubmit={submitHold} className="relative w-full max-w-md rounded-xl bg-white shadow-xl p-6">
                        <h2 className="text-lg font-semibold text-slate-900">
                            {customer.on_hold ? 'Release credit hold' : 'Place on credit hold'}
                        </h2>
                        {!customer.on_hold && (
                            <div className="mt-4">
                                <label htmlFor="hold-reason" className="block text-sm font-medium text-slate-700">Reason</label>
                                <input
                                    id="hold-reason"
                                    autoFocus
                                    value={holdForm.data.hold_reason}
                                    onChange={(e) => holdForm.setData('hold_reason', e.target.value)}
                                    placeholder="e.g. Overdue beyond 60 days"
                                    className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                />
                                {holdForm.errors.on_hold && <p className="mt-1 text-xs text-red-600">{holdForm.errors.on_hold}</p>}
                            </div>
                        )}
                        <div className="mt-6 flex justify-end gap-3">
                            <button type="button" onClick={() => setHoldOpen(false)} className="rounded-lg px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100">Cancel</button>
                            <button type="submit" disabled={holdForm.processing}
                                className="rounded-lg bg-orange-700 px-5 py-2.5 text-sm font-medium text-white hover:bg-orange-800 disabled:opacity-40">
                                {customer.on_hold ? 'Release' : 'Place on hold'}
                            </button>
                        </div>
                    </form>
                </div>
            )}
            {can('customers.forget') && !customer.is_walk_in && (
                <div className="mt-6 max-w-5xl text-right">
                    <button type="button" onClick={() => setForgetOpen(true)} className="min-h-11 text-base font-medium text-red-700 underline">Remove their details</button>
                </div>
            )}
            <ConfirmDialog open={forgetOpen} destructive title={`Remove the details of ${customer.name}?`} message="Phone, address, email and notes are deleted for good. Use this when the person asks for it. If they bought something in the last five years, the name stays, because the tax law wants the invoices kept." confirmLabel="Remove for good" onCancel={() => setForgetOpen(false)} onConfirm={() => router.post(route('customers.forget', customer.id), {}, { onFinish: () => setForgetOpen(false) })} />
        </ModuleLayout>
    );
}
