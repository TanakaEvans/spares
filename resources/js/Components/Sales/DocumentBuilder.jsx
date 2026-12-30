import { VatOnly } from '@/lib/can';
import { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/sales';
import MoneyDisplay from '@/Components/MoneyDisplay';
import CustomerPicker from '@/Components/Pos/CustomerPicker';
import PartPicker from '@/Components/Sales/PartPicker';
import LinesEditor from '@/Components/Sales/LinesEditor';
import FormField from '@/Components/FormField';
import PaymentDialog from '@/Components/Sales/PaymentDialog';
import KitDialog from '@/Components/Kits/KitDialog';
import { kitPayload, kitProblem, newRef, refreshKits } from '@/Components/Kits/kits';
import { cartTotals, getJson, round2 } from '@/Components/Pos/posMath';
import Select from '@/Components/Select';

const asLine = (part, qty) => ({
    part_id: part.id, part_number: part.part_number, description: part.description, qty, vat_type: part.vat_type, unit_price: part.price, discount_pct: 0,
    available: part.available, on_hand: part.on_hand, bin: part.bin, category: part.category, deposit: part.deposit ?? 0,
});
const read = (key) => { try { return JSON.parse(localStorage.getItem(key)); } catch { return null; } };

/**
 * Line-entry screen shared by quotation and order capture: till-grade part
 * search, customer-priced lines that re-resolve when the customer changes,
 * crash-safe draft, one-shot submit. The page supplies submit route and
 * the sidebar note describing what the document does to stock.
 * `layby`: {leastPct} takes a deposit when it is saved; {old} puts goods on a lay-by that has none.
 */
export default function DocumentBuilder({ walkIn, vatRate, title, breadcrumbs, submitTo, draftKey, submitLabel, sideNote, emptyHint, prefill, special, layby }) {
    const [customer, setCustomer] = useState(() => prefill?.customer ?? read(draftKey)?.customer ?? { ...walkIn, is_walk_in: true });
    const [lines, setLines] = useState(() => (prefill?.part ? [asLine(prefill.part, 1)] : read(draftKey)?.lines ?? []));
    const [kits, setKits] = useState(() => (prefill?.part ? [] : read(draftKey)?.kits ?? []));
    const [kitOpen, setKitOpen] = useState(null);
    const [deposit, setDeposit] = useState(null); // null = what the shop usually asks
    const [method, setMethod] = useState('cash');
    const [notes, setNotes] = useState('');
    const [paying, setPaying] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState(null);

    useEffect(() => {
        try { localStorage.setItem(draftKey, JSON.stringify({ customer, lines, kits })); } catch { /* storage unavailable */ }
    }, [customer, lines, kits]);

    // The customer's price list governs every line — re-resolve on change.
    async function changeCustomer(next) {
        setCustomer(next);
        refreshKits(kits, next.id).then(setKits);
        const current = await Promise.all(lines.map(async (l) => {
            try {
                const { parts } = await getJson('sales.pos.part-lookup', { q: l.part_number, customer_id: next.id, exact: 1 });
                const p = parts?.[0];
                return p?.priced ? { part_id: l.part_id, price: p.price } : null;
            } catch { return null; }
        }));
        const map = Object.fromEntries(current.filter(Boolean).map((r) => [r.part_id, r.price]));
        setLines((prev) => prev.map((l) => ({ ...l, unit_price: map[l.part_id] ?? l.unit_price })));
    }

    function addPart(part, qty = 1) {
        setLines((prev) => prev.some((l) => l.part_id === part.id)
            ? prev.map((l) => (l.part_id === part.id ? { ...l, qty: Math.round((l.qty + qty) * 100) / 100 } : l))
            : [...prev, asLine(part, qty)]);
    }

    const totals = cartTotals(lines, vatRate, kits);
    const count = lines.length + kits.length;
    // Not on the shelf: the order becomes a request to the buyer, with a deposit.
    const short = (lines.some((l) => l.qty > Number(l.available ?? 0)) || kits.some((k) => k.work.lines.some((l) => !l.off && l.part_id && l.available < l.qty)));
    const missing = !!special && short;
    const old = layby?.old;
    const least = layby && !old ? round2(totals.total * layby.leastPct / 100) : 0;
    const asked = deposit ?? round2(totals.total * (special?.depositPct ?? layby?.leastPct ?? 0) / 100);
    const laybyProblem = !layby ? null : customer.is_walk_in ? 'Choose the customer first, so we know whose goods these are.' : count > 0 && short ? 'All the goods must be on the shelf. Take off what is not here, or use a customer order.'
        : old ? null : Number(asked) < least ? `The deposit must be at least ${least.toFixed(2)}.` : Number(asked) > totals.total ? 'The deposit is more than the total.' : null;
    const problem = kitProblem(kits) ?? laybyProblem ?? (missing && customer.is_walk_in ? 'Choose the customer first, so we know whom to call when the part is here.' : missing && asked > totals.total ? 'The deposit is more than the order.' : null);

    const forget = () => { try { localStorage.removeItem(draftKey); } catch { /* noop */ } };
    const goods = () => ({ customer_id: customer.id, kits: kitPayload(kits), lines: lines.map((l) => ({ part_id: l.part_id, qty: l.qty, unit_price: l.unit_price, discount_pct: l.discount_pct })) });

    function submit() {
        if (layby && !old && Number(asked) > 0) { setPaying(true); return; }
        setProcessing(true); setError(null);
        router.post(missing ? route('sales.special-orders.store') : submitTo, {
            ...goods(),
            ...(layby ? { payments: [], notes } : {}),
            ...(missing ? { deposit: Number(asked) || 0, deposit_method: Number(asked) > 0 ? method : null } : {}),
        }, {
            onSuccess: forget,
            onError: (e) => { setError(Object.values(e)[0]); setProcessing(false); },
            onFinish: () => setProcessing(false),
        });
    }

    return (
        <ModuleLayout navConfig={navConfig} title={title} breadcrumbs={breadcrumbs}>
            <div
                className="grid grid-cols-1 lg:grid-cols-3 gap-6"
                onKeyDown={(e) => { if (e.key === 'Enter' && e.ctrlKey) { e.preventDefault(); if (count && !problem) submit(); } }}
            >
                <div className="lg:col-span-2 space-y-4">
                    <PartPicker customerId={customer.id} vatRate={vatRate} onPick={addPart} onKit={(k) => setKitOpen({ kit_id: k.id, name: k.name })} autoFocus
                        placeholder='Search or scan — e.g. "hilux brake pad", or 3*AF213' />
                    {error && <div role="alert" className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{error}</div>}
                    <LinesEditor lines={lines} setLines={setLines} vatRate={vatRate} emptyHint={emptyHint} kits={kits} onEditKit={setKitOpen} onRemoveKit={(ref) => setKits((prev) => prev.filter((k) => k.ref !== ref))} />
                </div>

                <div className="space-y-4">
                    <div className="rounded-xl border border-slate-100 bg-white p-4">
                        {old ? <p className="text-base text-slate-900">{customer.name}</p> : <CustomerPicker customer={customer} walkIn={walkIn} onChange={changeCustomer} />}
                    </div>

                    <div className="rounded-xl border border-slate-100 bg-white p-5 space-y-3">
                        {sideNote}
                        <div className="flex justify-between text-sm text-slate-500"><span>Subtotal (excl)</span><span className="tabular-nums">{totals.subtotal.toFixed(2)}</span></div>
                        {totals.deposit > 0 && <div className="flex justify-between text-sm text-slate-600"><span>Held for old units</span><span className="tabular-nums">{totals.deposit.toFixed(2)}</span></div>}
                        <VatOnly amount={totals.vat}><div className="flex justify-between text-sm text-slate-500"><span>VAT</span><span className="tabular-nums">{totals.vat.toFixed(2)}</span></div></VatOnly>
                        <div className="flex justify-between border-t border-slate-100 pt-2 text-lg font-bold text-slate-900"><span>Total</span><span className="tabular-nums"><MoneyDisplay amount={totals.total} /></span></div>
                        {missing && (
                            <div className="space-y-3 rounded-lg border border-amber-300 bg-amber-50 p-3">
                                <p className="text-sm text-amber-900">Not everything is on the shelf. The missing parts go to <strong>What to order</strong>, and we tell the customer when they are here.</p>
                                <FormField label="Deposit now" htmlFor="so-deposit"><input id="so-deposit" type="number" min="0" step="0.01" value={asked} onChange={(e) => setDeposit(e.target.value)} /></FormField>
                                {Number(asked) > 0 && <FormField label="Paid by" htmlFor="so-method"><Select id="so-method" value={method} onChange={(e) => setMethod(e.target.value)}><option value="cash">Cash</option><option value="card">Card</option><option value="eft">EFT</option></Select></FormField>}
                            </div>
                        )}
                        {layby && !old && (<>
                            <FormField label="Deposit now" htmlFor="lb-deposit" help={`At least ${least.toFixed(2)} (${layby.leastPct}%).`}><input id="lb-deposit" type="number" min="0" step="0.01" value={asked} onChange={(e) => setDeposit(e.target.value)} /></FormField>
                            <FormField label="Note" htmlFor="lb-notes"><textarea id="lb-notes" rows={2} maxLength={500} value={notes} onChange={(e) => setNotes(e.target.value)} /></FormField>
                        </>)}
                        {problem && <p className="text-sm font-medium text-amber-900">{problem}</p>}
                        <button type="button" disabled={processing || count === 0 || !!problem} onClick={submit}
                            className="mt-2 w-full rounded-lg bg-orange-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-orange-800 disabled:opacity-40 disabled:cursor-not-allowed">
                            {processing ? 'Saving…' : missing ? 'Order it for the customer' : submitLabel}
                        </button>
                        <p className="text-center text-xs text-slate-600">Ctrl+Enter to save</p>
                    </div>
                </div>
            </div>
            {layby && !old && <PaymentDialog open={paying} onClose={() => setPaying(false)} title="Deposit on lay-by" subtitle={customer.name} total={round2(Number(asked) || 0)}
                submitTo={submitTo} extraData={{ ...goods(), notes }} submitLabel="Take the deposit" onPaid={forget} />}
            <KitDialog kit={kitOpen} customerId={customer.id} vatRate={vatRate} submitLabel={kitOpen?.ref ? 'Save' : 'Add kit'} onClose={() => setKitOpen(null)}
                onDone={(done) => { setKits((prev) => (kitOpen.ref ? prev.map((k) => (k.ref === kitOpen.ref ? { ...k, ...done } : k)) : [...prev, { ref: newRef(), ...done }])); setKitOpen(null); }} />
        </ModuleLayout>
    );
}
