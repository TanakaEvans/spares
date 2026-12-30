import { today } from '@/lib/local';
import { useEffect, useRef, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { Search, UserRound, X } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/finance';
import FormField from '@/Components/FormField';
import PayWith, { usePayWith } from '@/Components/PayWith';
import FindRows from '@/Components/FindRows';

const money = (n) => Number(n || 0).toFixed(2);

export default function ReceiptCreate({ branches, preselected }) {
    const [customer, setCustomer] = useState(null);
    const [openInvoices, setOpenInvoices] = useState([]);
    const [alloc, setAlloc] = useState({}); // {invoiceId: amount}
    const [byHand, setByHand] = useState(false); // the user shared the money out themselves
    const [query, setQuery] = useState('');
    const [results, setResults] = useState([]);
    const [form, setForm] = useState({ branch_id: branches[0]?.id ?? '', receipt_date: today(), method: 'eft', amount: '', reference: '' });
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState(null);
    const timer = useRef(null);

    useEffect(() => {
        clearTimeout(timer.current);
        if (query.trim().length < 2) { setResults([]); return; }
        timer.current = setTimeout(async () => {
            try {
                const res = await fetch(route('finance.receipts.customer-lookup') + '?' + new URLSearchParams({ q: query }), { headers: { Accept: 'application/json' } });
                setResults((await res.json()).customers ?? []);
            } catch { /* keep */ }
        }, 200);
        return () => clearTimeout(timer.current);
    }, [query]);

    async function pickCustomer(c, branch = form.branch_id) {
        setQuery(''); setResults([]);
        const res = await fetch(route('finance.receipts.customer-lookup') + '?' + new URLSearchParams({ customer_id: c.id, branch_id: branch }), { headers: { Accept: 'application/json' } });
        const data = await res.json();
        setCustomer({ ...data.customer, ar_balance: data.ar_balance });
        setOpenInvoices(data.open_invoices ?? []);
        setAlloc({}); setByHand(false);
        setForm((prev) => ({ ...prev, amount: '' }));
    }

    // Arrived from an invoice or a customer's page: they are already chosen.
    useEffect(() => { if (preselected) pickCustomer({ id: preselected }); }, [preselected]);

    const setF = (k, v) => {
        setForm((prev) => ({ ...prev, [k]: v }));
        if (k === 'branch_id' && customer) pickCustomer(customer, v); // another branch may be another company, with other invoices
    };
    const allocTotal = Object.values(alloc).reduce((n, v) => n + (Number(v) || 0), 0);
    const pay = usePayWith(form, openInvoices.reduce((n, i) => n + Number(i.outstanding), 0));
    const amount = pay.amount;

    function autoSettle(paid = amount) {
        let remaining = paid;
        const next = {};
        for (const inv of openInvoices) {
            if (remaining <= 0) break;
            const take = Math.min(remaining, inv.outstanding);
            next[inv.id] = Number(take.toFixed(2));
            remaining -= take;
        }
        setAlloc(next);
    }

    function submit() {
        setProcessing(true); setError(null);
        router.post(route('finance.receipts.store'), {
            ...form,
            customer_id: customer.id,
            amount,
            ...pay.send(),
            allocations: Object.entries(alloc)
                .filter(([, v]) => Number(v) > 0)
                .map(([document_id, v]) => ({ document_id: Number(document_id), amount: Number(v) })),
        }, { onError: (e) => { setError(Object.values(e)[0]); setProcessing(false); }, onFinish: () => setProcessing(false) });
    }

    const input = 'w-full rounded-lg border border-slate-300 px-3 py-2 text-sm';

    return (
        <ModuleLayout
            navConfig={navConfig}
            title="Record money received"
            breadcrumbs={[
                { label: 'Money', href: route('modules.show', 'finance') },
                { label: 'Money received', href: route('finance.receipts.index') },
                { label: 'Record money received' },
            ]}
        >
            <Head title="Record money received" />

            {error && <div className="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{error}</div>}

            <div className="max-w-3xl space-y-6">
                {/* Customer */}
                <div className="rounded-xl border border-slate-100 bg-white p-5">
                    {customer ? (
                        <div className="flex items-center justify-between">
                            <div className="flex items-center gap-2">
                                <UserRound className="w-4 h-4 text-slate-600" />
                                <div>
                                    <div className="text-sm font-semibold text-slate-800">{customer.name}</div>
                                    <div className="text-xs text-slate-600">{customer.customer_number} · owes {money(customer.ar_balance)}</div>
                                </div>
                            </div>
                            <button onClick={() => { setCustomer(null); setOpenInvoices([]); setAlloc({}); }} aria-label="Change" className="p-1 text-slate-500 hover:text-slate-600"><X className="w-4 h-4" /></button>
                        </div>
                    ) : (
                        <div className="relative">
                            <Search className="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-600" />
                            <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Search customer…" aria-label="Search customer" className="w-full rounded-lg border border-slate-300 pl-9 pr-3 py-2 text-sm" />
                            {results.length > 0 && (
                                <ul className="absolute z-30 mt-1 w-full rounded-lg bg-white shadow-lg border border-slate-100 overflow-hidden">
                                    {results.map((c) => (
                                        <li key={c.id}>
                                            <button type="button" onClick={() => pickCustomer(c)} className="w-full px-3 py-2 text-left text-sm hover:bg-orange-50">
                                                {c.name} <span className="text-xs text-slate-600">{c.customer_number}</span>
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    )}
                </div>

                {customer && (
                    <>
                        <div className="rounded-xl border border-slate-100 bg-white p-5 grid grid-cols-1 md:grid-cols-4 gap-4">
                            <FormField label="Date" htmlFor="r-date" required><input id="r-date" type="date" value={form.receipt_date} onChange={(e) => setF('receipt_date', e.target.value)} className={input} /></FormField>
                            <PayWith id="r" form={form} input={input} pay={pay} methods={[['eft', 'EFT'], ['cash', 'Cash'], ['card', 'Card'], ['bank_transfer', 'Bank transfer']]}
                                setMethod={(m) => { setF('method', m); setF('amount', ''); setByHand(false); setAlloc({}); }}
                                setAmount={(v) => { setF('amount', v); if (!byHand) autoSettle(pay.worthOf(v)); }} />
                            <FormField label="Reference" htmlFor="r-ref"><input id="r-ref" value={form.reference} onChange={(e) => setF('reference', e.target.value)} className={input} /></FormField>
                        </div>

                        <div className="rounded-xl border border-slate-100 bg-white overflow-hidden">
                            <div className="flex items-center justify-between px-4 py-2.5 border-b border-slate-100">
                                <h2 className="text-base font-semibold text-slate-900">Which invoices does this pay?</h2>
                                <button type="button" onClick={() => { setByHand(false); autoSettle(); }} disabled={!amount} className="text-xs font-medium text-orange-600 hover:text-orange-700 disabled:opacity-40">Oldest first</button>
                            </div>
                            {openInvoices.length === 0 ? (
                                <p className="px-4 py-6 text-center text-sm text-slate-600">No open invoices — the money stays on their account.</p>
                            ) : (
                                <FindRows><table className="w-full text-sm">
                                    <thead>
                                        <tr className="text-left text-xs text-slate-600 border-b border-slate-100">
                                            <th className="px-4 py-2">Invoice</th>
                                            <th className="px-2 py-2">Due</th>
                                            <th className="px-2 py-2 text-right">Outstanding</th>
                                            <th className="px-4 py-2 text-right w-32">Pay now</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-50">
                                        {openInvoices.map((inv) => (
                                            <tr key={inv.id}>
                                                <td className="px-4 py-2 font-mono text-slate-700">{inv.document_number}</td>
                                                <td className="px-2 py-2 tabular-nums text-slate-600">{inv.due_date}</td>
                                                <td className="px-2 py-2 text-right tabular-nums text-slate-600">{money(inv.outstanding)}</td>
                                                <td className="px-4 py-2 text-right">
                                                    <input type="number" step="0.01" min="0" max={inv.outstanding}
                                                        value={alloc[inv.id] ?? ''} aria-label={`Pay now ${inv.document_number}`}
                                                        onChange={(e) => { setByHand(true); setAlloc((prev) => ({ ...prev, [inv.id]: Math.min(inv.outstanding, Number(e.target.value) || 0) })); }}
                                                        className="w-28 rounded border border-slate-300 px-2 py-1 text-right tabular-nums" />
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table></FindRows>
                            )}
                            <div className="flex justify-between px-4 py-2.5 border-t border-slate-100 text-sm">
                                <span className="text-slate-500">Used {money(allocTotal)} of {money(amount)}</span>
                                <span className={allocTotal > amount + 0.001 ? 'text-red-600 font-medium' : 'text-slate-500'}>
                                    {amount - allocTotal > 0.001 ? `${money(amount - allocTotal)} on account` : 'All used'}
                                </span>
                            </div>
                        </div>

                        <div className="flex justify-end gap-3">
                            <button type="button" onClick={() => window.history.back()} className="rounded-lg px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100">Cancel</button>
                            <button type="button" onClick={submit} disabled={processing || !amount || allocTotal > amount + 0.001}
                                className="rounded-lg bg-orange-700 px-5 py-2.5 text-sm font-medium text-white hover:bg-orange-800 disabled:opacity-40 disabled:cursor-not-allowed">
                                {processing ? 'Saving…' : 'Save payment'}
                            </button>
                        </div>
                    </>
                )}
            </div>
        </ModuleLayout>
    );
}
