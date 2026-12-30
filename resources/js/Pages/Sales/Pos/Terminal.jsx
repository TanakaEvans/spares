import { place } from '@/lib/local';
import { useCan, VatOnly } from '@/lib/can';
import { useEffect, useMemo, useRef, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ScanBarcode, AlertTriangle, X, Banknote, CreditCard, BookUser, PauseCircle, PlayCircle, Eraser,
    Maximize2, Minimize2, Store, UserRound, Clock, Receipt, Keyboard, Landmark, Wallet,
} from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/sales';
import MoneyDisplay from '@/Components/MoneyDisplay';
import ConfirmDialog from '@/Components/ConfirmDialog';
import PartResults from '@/Components/Pos/PartResults';
import SearchFilters from '@/Components/Pos/SearchFilters';
import CartPanel from '@/Components/Pos/CartPanel';
import CustomerPicker from '@/Components/Pos/CustomerPicker';
import TenderDialog, { accountBlockReason } from '@/Components/Pos/TenderDialog';
import SaleCompleteDialog from '@/Components/Pos/SaleCompleteDialog';
import RecallDialog from '@/Components/Pos/RecallDialog';
import LostSaleDialog from '@/Components/Pos/LostSaleDialog';
import KitDialog from '@/Components/Kits/KitDialog';
import { Card } from '@/Components/MyBusiness';
import StartShift from '@/Components/ShiftCount';
import { kitProblem, newRef, refreshKits } from '@/Components/Kits/kits';
import { newKey } from '@/offline/store';
import { cartTotals, fmt, getJson, inclPrice, rateOf, parseQuery, round2, stockState, tillStore } from '@/Components/Pos/posMath';

const SHORTCUTS = [
    ['F2', 'Customer'], ['F3', 'Clear sale'], ['F4', 'Split pay'], ['F5', 'Cash'], ['F6', 'Card'], ['F7', 'Account'],
    ['F8', 'Hold sale'], ['F9', 'Held sales'], ['F10', 'Full screen'], ['↑↓', 'Pick line'], ['+ −', 'Qty'], ['Del', 'Remove line'],
];

/**
 * Counter sales till (Module 2.1) — keyboard-first, scan-focused: find → cart →
 * tender → receipt → next customer without leaving the screen. Prices,
 * availability, credit and discount authority are all re-verified server-side.
 */
const saleAction = 'inline-flex h-8 items-center gap-1 rounded-lg px-2 font-medium text-slate-700 enabled:hover:bg-slate-200 [&_kbd]:font-mono [&_kbd]:text-slate-600';

export default function PosTerminal(props) {
    // Shifts are on and this person has none: count the drawer first.
    if (props.shift && !props.shift.open) {
        return (
            <ModuleLayout navConfig={navConfig} title="Counter sale" breadcrumbs={[{ label: 'Sell', href: route('modules.show', 'sales') }, { label: 'Counter sale' }]}>
                <Head title="Counter sale" />
                <Card title="Start your shift" className="max-w-2xl"><StartShift tills={props.shift.tills} lastLeft={props.shift.lastLeft} /></Card>
            </ModuleLayout>
        );
    }
    return <Till {...props} />;
}

function Till({ branch, walkIn, maxDiscount, vatRate, allowNegative, topSellers = [], categories = [], filterChoices, today, completedSale, openKit, fiscalState, shift = null, defaultPaymentMethod = 'cash' }) {
    const { errors, auth } = usePage().props;
    const { can } = useCan();
    const walkInCustomer = useMemo(() => ({ ...walkIn, is_walk_in: true }), [walkIn]);

    // ── Cart (restored after a crash/refresh unless a sale just posted) ──
    const restored = useMemo(() => (completedSale ? null : tillStore.cart(branch.id)), []);
    const [customer, setCustomer] = useState(restored?.customer ?? walkInCustomer);
    const [lines, setLines] = useState(restored?.lines ?? []);
    const [kits, setKits] = useState(restored?.kits ?? []);
    const [kitOpen, setKitOpen] = useState(openKit ? { kit_id: openKit.id, name: openKit.name } : null);
    const [lost, setLost] = useState(null);
    const [saleKey, setSaleKey] = useState(() => restored?.key ?? newKey()); // one sale, one invoice, also when the line drops
    const [selected, setSelected] = useState(null);
    const [notice, setNotice] = useState(restored ? { tone: 'info', text: 'Your unfinished sale is still here.' } : null);

    // ── Search / browse ──
    const [query, setQuery] = useState('');
    const [category, setCategory] = useState(null);
    const [filters, setFilters] = useState({}); // make, model, year, engine, brand, supplier, shelf, in stock
    const filterKey = JSON.stringify(filters);
    const filtering = Object.values(filters).some(Boolean);
    const [results, setResults] = useState([]);
    const [foundKits, setFoundKits] = useState([]);
    const [read, setRead] = useState(null); // a VIN, number plate or engine number, and the car it stands for
    const [loading, setLoading] = useState(false);
    const [highlight, setHighlight] = useState(0);

    // ── Dialogs / chrome ──
    const [tenderMode, setTenderMode] = useState(null);
    const [recallOpen, setRecallOpen] = useState(false);
    const [clearOpen, setClearOpen] = useState(false);
    const [customerOpenRequest, setCustomerOpenRequest] = useState(0);
    const [suspended, setSuspended] = useState(() => tillStore.suspended(branch.id));
    const [sale, setSale] = useState(completedSale ?? null);
    const [focusMode, setFocusMode] = useState(() => tillStore.focus());
    const [clock, setClock] = useState(() => new Date());

    const scanRef = useRef(null);
    const timer = useRef(null);
    const arrowed = useRef(null); // the words for which the cashier moved through the list
    const { qty: queryQty, term } = parseQuery(query);
    const totals = cartTotals(lines, vatRate, kits);
    const count = lines.length + kits.length;
    const dialogOpen = !!kitOpen || !!lost || !!tenderMode || recallOpen || clearOpen || !!sale;

    const refocus = () => setTimeout(() => scanRef.current?.focus(), 0);
    const flash = (text, tone = 'info') => setNotice({ text, tone });

    useEffect(() => { refocus(); const t = setInterval(() => setClock(new Date()), 30000); return () => clearInterval(t); }, []);
    useEffect(() => { tillStore.setCart(branch.id, count ? { key: saleKey, customer, lines, kits } : null); }, [lines, kits, customer, saleKey]);
    useEffect(() => { tillStore.setFocus(focusMode); }, [focusMode]);
    useEffect(() => { if (completedSale) { setSale(completedSale); tillStore.setCart(branch.id, null); } }, [completedSale?.id]);
    useEffect(() => { if (!dialogOpen) refocus(); }, [dialogOpen]);

    // ── Live search / category browse ──
    useEffect(() => {
        clearTimeout(timer.current);
        if (term.length < 2 && !category && !filtering) { setResults([]); setFoundKits([]); setRead(null); setLoading(false); return; }
        setLoading(true);
        let old = false; // an answer to words that are not there any more
        timer.current = setTimeout(async () => {
            try {
                const json = await getJson('sales.pos.part-lookup', { q: term, customer_id: customer.id, ...(category ? { category_id: category.id } : {}), ...Object.fromEntries(Object.entries(filters).filter(([, v]) => v)) });
                if (old) return;
                setResults(json.parts ?? []); setFoundKits(json.kits ?? []); setRead(json.read ?? null);
                setHighlight(0);
            } catch { /* offline — keep prior results */ } finally { if (!old) setLoading(false); }
        }, 180);
        return () => { old = true; clearTimeout(timer.current); };
    }, [term, category?.id, customer.id, filterKey]);

    // Nothing found and the words stay there: that is a customer we could not help. Written down without asking.
    useEffect(() => {
        if (loading || read || category || filtering || term.length < 3 || results.length > 0 || foundKits.length > 0 || !can('inventory.asked-for.store')) return undefined;
        const wait = setTimeout(() => { window.axios.post(route('inventory.asked-for.store'), { reason: 'not_found', search_text: term }).catch(() => {}); }, 2500);
        return () => clearTimeout(wait);
    }, [term, loading, read, results.length, foundKits.length]);

    // ── Cart operations ──
    const availableText = (n) => fmt(Math.max(Number(n) || 0, 0)).replace('.00', '');

    function addPart(part, qty = 1) {
        const avail = Number(part.available ?? part.on_hand ?? 0);
        const i = lines.findIndex((l) => l.part_id === part.id);
        const nextQty = round2((i >= 0 ? lines[i].qty : 0) + qty);
        if (stockState(part, allowNegative).blocked || (!allowNegative && nextQty > avail)) {
            flash(`${part.part_number}: only ${availableText(avail)} available here.`, 'error');
            return false;
        }
        if (i >= 0) {
            setLines(lines.map((l, idx) => (idx === i ? { ...l, qty: nextQty, available: part.available, on_hand: part.on_hand } : l)));
            setSelected(i);
        } else {
            setLines([...lines, {
                part_id: part.id, part_number: part.part_number, description: part.description, bin: part.bin,
                qty: nextQty, unit_price: part.price, vat_type: part.vat_type, discount_pct: 0, priced: part.priced, cost: part.cost ?? 0,
                price_source: part.price_source, special: part.special, was: part.was, on_hand: part.on_hand, available: part.available, deposit: part.deposit ?? 0, by_measure: part.by_measure,
            }]);
            setSelected(lines.length);
        }
        setQuery(''); setCategory(null); setResults([]); setNotice(null);
        if (!part.priced) flash(`${part.part_number} has no selling price — enter one in the cart (not below cost).`, 'warn');
        refocus();
        return true;
    }

    /** Exact lookup by number/barcode (scanner Enter, supersession jump, tiles for trade pricing). */
    async function addByNumber(number, qty = 1) {
        try {
            const json = await getJson('sales.pos.part-lookup', { q: number, exact: 1, customer_id: customer.id });
            const hit = json.parts?.[0];
            if (!hit && json.read) return false; // a car, not a part: its parts come up in the list
            if (hit) {
                if (hit.superseded_by && stockState(hit, allowNegative).blocked) {
                    flash(`${hit.part_number} is out of stock and replaced by ${hit.superseded_by} — search that number.`, 'error');
                    return false;
                }
                const ok = addPart(hit, qty);
                if (ok && hit.superseded_by) flash(`${hit.part_number} is replaced by ${hit.superseded_by} — both can be sold.`, 'info');
                return ok;
            }
        } catch { /* fall through */ }
        flash(`No part matches "${number}". Try the OEM number, a description word, or browse a category.`, 'error');
        return false;
    }

    function setQty(i, qty) {
        const line = lines[i];
        if (!line) return;
        const avail = Number(line.available ?? line.on_hand ?? 0);
        if (!allowNegative && qty > avail && qty > line.qty) { flash(`${line.part_number}: only ${availableText(avail)} available here.`, 'error'); return; }
        setLines(lines.map((l, idx) => (idx === i ? { ...l, qty: round2(Math.max(qty, 0)) } : l)));
    }
    const setDiscount = (i, pct) => setLines((prev) => prev.map((l, idx) => (idx === i ? { ...l, discount_pct: pct } : l)));
    /** Cashier enters a selling price (incl. VAT) for an unpriced part → store it VAT-exclusive. */
    const setLinePrice = (i, incl) => setLines((prev) => prev.map((l, idx) => (idx === i ? { ...l, unit_price: round2((Number(incl) || 0) / (1 + rateOf(l, vatRate) / 100)) } : l)));
    const removeLine = (i) => { setLines((prev) => prev.filter((_, idx) => idx !== i)); setSelected((s) => (s === null ? null : Math.max(0, Math.min(s, lines.length - 2)))); };
    const setOldUnit = (i, here) => setLines((prev) => prev.map((l, idx) => (idx === i ? { ...l, old_unit_in: here } : l)));
    function keepKit(done) {
        setKits((prev) => (kitOpen.ref ? prev.map((k) => (k.ref === kitOpen.ref ? { ...k, ...done } : k)) : [...prev, { ref: newRef(), old_unit_in: false, ...done }]));
        setKitOpen(null); setQuery(''); setCategory(null); setNotice(null);
    }
    const resetSale = () => { setSaleKey(newKey()); setLines([]); setKits([]); setCustomer(walkInCustomer); setSelected(null); setQuery(''); setCategory(null); };

    /** Customer or recall changed the price list → re-price every line (server would reject a stale total). */
    async function reprice(forCustomer, sourceLines, message, sourceKits = kits) {
        if (sourceKits.length) setKits(await refreshKits(sourceKits, forCustomer.id));
        if (sourceLines.length === 0) return;
        let changed = 0;
        const next = await Promise.all(sourceLines.map(async (l) => {
            try {
                const hit = (await getJson('sales.pos.part-lookup', { q: l.part_number, exact: 1, customer_id: forCustomer.id })).parts?.[0];
                if (hit) {
                    // Keep a manual price the cashier already entered for an unpriced part.
                    if (!hit.priced) {
                        return { ...l, priced: false, cost: hit.cost ?? l.cost, on_hand: hit.on_hand, available: hit.available, bin: hit.bin };
                    }
                    const priceChanged = Math.abs(hit.price - l.unit_price) > 0.001;
                    if (priceChanged) changed++;
                    return { ...l, vat_type: hit.vat_type, unit_price: hit.price, priced: hit.priced, price_source: hit.price_source, special: hit.special, was: hit.was, cost: hit.cost ?? l.cost, on_hand: hit.on_hand, available: hit.available, bin: hit.bin, priceChanged };
                }
            } catch { /* keep line */ }
            return l;
        }));
        setLines(next);
        flash(changed ? `${message} — ${changed} price${changed === 1 ? '' : 's'} updated; check the cart.` : message, changed ? 'warn' : 'info');
    }

    function changeCustomer(c) {
        setCustomer(c);
        reprice(c, lines, `Customer set to ${c.name}`);
        refocus();
    }

    // ── Suspend / recall ──
    function suspendSale() {
        if (count === 0) return;
        const entry = { id: Date.now(), at: new Date().toISOString(), customer, lines, kits, total: totals.total };
        const next = [entry, ...tillStore.suspended(branch.id)].slice(0, 20);
        tillStore.setSuspended(branch.id, next);
        setSuspended(next);
        resetSale();
        flash(`Sale on hold (${fmt(entry.total)}). Press F9 to get it back.`);
        refocus();
    }
    async function recallSale(entry) {
        if (count > 0) { flash('Finish, hold or clear this sale first.', 'error'); return; }
        const next = tillStore.suspended(branch.id).filter((s) => s.id !== entry.id);
        tillStore.setSuspended(branch.id, next);
        setSuspended(next);
        setRecallOpen(false);
        setCustomer(entry.customer);
        setLines(entry.lines);
        setKits(entry.kits ?? []);
        await reprice(entry.customer, entry.lines, 'Sale opened again', entry.kits ?? []);
    }
    function discardSuspended(entry) {
        const next = tillStore.suspended(branch.id).filter((s) => s.id !== entry.id);
        tillStore.setSuspended(branch.id, next);
        setSuspended(next);
    }

    // ── Charge readiness: disabled-with-reason (ui-rules) ──
    const shortLine = !allowNegative && lines.find((l) => l.qty > Number(l.available ?? l.on_hand ?? 0));
    const needsPrice = lines.find((l) => !l.priced && !(l.unit_price > 0));
    const belowCost = lines.find((l) => !l.priced && l.unit_price > 0 && Number(l.cost || 0) > 0 && l.unit_price < Number(l.cost) - 0.004);
    const shortKit = !allowNegative && kits.find((k) => k.work.can_make !== null && k.work.can_make < k.work.qty);
    const chargeBlock = count === 0 ? 'Add a part first.'
        : kitProblem(kits) ? kitProblem(kits)
        : shortKit ? `Not enough ${shortKit.work.short_part} for ${shortKit.work.name}.`
        : needsPrice ? `Enter a selling price for ${needsPrice.part_number}.`
        : belowCost ? `${belowCost.part_number}: price is below cost — raise it to at least ${fmt(inclPrice(belowCost.cost, rateOf(belowCost, vatRate)))} incl.`
        : lines.some((l) => !(l.qty > 0)) ? 'Every line needs a quantity above 0.'
        : shortLine ? `Not enough stock for ${shortLine.part_number}.`
        : null;
    const accountBlock = accountBlockReason(customer);
    const openTender = (mode) => {
        if (chargeBlock) { flash(chargeBlock, 'error'); return; }
        if (mode === 'account' && accountBlock) { flash(accountBlock, 'error'); return; }
        setTenderMode(mode);
    };

    // ── Keyboard: scan box ──
    function onScanKey(e) {
        const hasResults = results.length > 0 && (term.length >= 2 || category || filtering);
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (hasResults) { arrowed.current = term; setHighlight((h) => Math.min(h + 1, results.length - 1)); }
            else if (lines.length) setSelected((s) => (s === null ? 0 : Math.min(s + 1, lines.length - 1)));
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (hasResults) { arrowed.current = term; setHighlight((h) => Math.max(h - 1, 0)); }
            else if (lines.length) setSelected((s) => (s === null ? lines.length - 1 : Math.max(s - 1, 0)));
        } else if (e.key === 'Enter') {
            e.preventDefault();
            // A scanner ends with Enter. The number of a car must never put the first part of the list in the sale.
            if (!loading && read && !read.rest && arrowed.current !== term) { flash('Choose the part, or type it behind the number, for example "brake pad".'); return; }
            if (term.length < 2) { if (hasResults && results[highlight]) addPart(results[highlight], queryQty); return; }
            if (!loading && results.length === 0 && foundKits.length > 0) { setKitOpen({ kit_id: foundKits[0].id, name: foundKits[0].name, qty: queryQty }); return; }
            const exact = results.find((p) => p.part_number.toLowerCase() === term.toLowerCase());
            if (exact) addPart(exact, queryQty);
            else if (hasResults && results[highlight] && !loading) addPart(results[highlight], queryQty);
            else addByNumber(term, queryQty);
        } else if (e.key === 'Escape') {
            if (query || category || filtering) { e.stopPropagation(); setQuery(''); setCategory(null); setFilters({}); }
        } else if (query === '' && selected !== null && lines[selected]) {
            if (e.key === '+' || e.key === '=') { e.preventDefault(); setQty(selected, lines[selected].qty + 1); }
            else if (e.key === '-') { e.preventDefault(); if (lines[selected].qty > 1) setQty(selected, lines[selected].qty - 1); }
            else if (e.key === 'Delete') { e.preventDefault(); removeLine(selected); }
        }
    }

    // ── Keyboard: global function keys (2.1: operable without a mouse) ──
    useEffect(() => {
        function onKey(e) {
            if (dialogOpen || document.querySelector('[role=dialog]')) return; // Radix dialogs own the keyboard while open
            const map = {
                F2: () => setCustomerOpenRequest((n) => n + 1),
                F3: () => count > 0 && setClearOpen(true),
                F4: () => openTender('split'),
                F5: () => openTender('cash'),
                F6: () => openTender('card'),
                F7: () => openTender('account'),
                F8: () => suspendSale(),
                F9: () => setRecallOpen(true),
                F10: () => setFocusMode((f) => !f),
            };
            if (map[e.key]) { e.preventDefault(); map[e.key](); }
            else if (e.key === 'Escape') setNotice(null);
        }
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    });

    const serverError = errors.sale || errors.discount || errors.lines;
    const toneClass = { info: 'border-slate-200 bg-white text-slate-700', warn: 'border-amber-200 bg-amber-50 text-amber-800', error: 'border-red-200 bg-red-50 text-red-700' };

    const till = (
        <div className={`${focusMode ? 'fixed inset-0 z-40 overflow-y-auto bg-slate-100 p-3' : 'lg:-my-3 lg:h-[calc(100vh-8.25rem)]'} flex flex-col gap-3 lg:gap-2.5`}>
            {/* Header strip: branch · cashier · today · clock · tools */}
            <div className="flex flex-wrap items-center gap-x-5 gap-y-1 rounded-xl bg-slate-900 px-4 py-1.5 text-sm text-slate-300">
                <span className="flex items-center gap-1.5 font-semibold text-white"><Store className="h-4 w-4 text-orange-400" />{branch.name}</span>
                <span className="flex items-center gap-1.5"><UserRound className="h-4 w-4" />{auth?.user?.name}</span>
                <span className="flex items-center gap-1.5" title="Your sales today">
                    <Receipt className="h-4 w-4" />{today.count} sale{today.count === 1 ? '' : 's'} today · <MoneyDisplay amount={today.total} className="font-semibold text-white" />
                </span>
                <span className="flex items-center gap-1.5"><Clock className="h-4 w-4" />{clock.toLocaleTimeString(place(), { hour: '2-digit', minute: '2-digit' })}</span>
                {fiscalState && <span role="status" title={fiscalState.title} className={`flex items-center gap-1.5 ${{ ok: '', warn: 'text-amber-300', fail: 'font-semibold text-red-300' }[fiscalState.status]}`}><Landmark className="h-4 w-4" />{fiscalState.words}</span>}
                {shift?.open && <Link href={route('finance.shifts.index')} className="flex items-center gap-1.5 underline underline-offset-2 hover:text-white"><Wallet className="h-4 w-4" />Shift since {new Date(shift.open).toLocaleTimeString(place(), { hour: '2-digit', minute: '2-digit' })}</Link>}
                <span className="ml-auto flex items-center gap-2">
                    {suspended.length > 0 && (
                        <button onClick={() => setRecallOpen(true)} className="rounded-full bg-amber-500/20 px-2.5 py-0.5 text-xs font-semibold text-amber-300 hover:bg-amber-500/30">
                            {suspended.length} suspended · F9
                        </button>
                    )}
                    <a href={route('reports.cashup')} target="_blank" rel="noreferrer" className="rounded-md px-2 py-1 text-xs hover:bg-slate-800 hover:text-white">Cash-up (X/Z)</a>
                    <button onClick={() => setFocusMode((f) => !f)} title="Full-screen till (F10)" className="rounded-md p-1.5 hover:bg-slate-800 hover:text-white">
                        {focusMode ? <Minimize2 className="h-4 w-4" /> : <Maximize2 className="h-4 w-4" />}
                    </button>
                </span>
            </div>

            {(serverError || notice) && (
                <div className={`flex items-start justify-between gap-2 rounded-lg border px-4 py-2 text-sm ${serverError ? toneClass.error : toneClass[notice.tone]}`} role="status">
                    <span className="flex items-start gap-2">{(serverError || notice?.tone === 'error') && <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />}{serverError || notice.text}</span>
                    {!serverError && <button onClick={() => setNotice(null)} aria-label="Dismiss" className="opacity-50 hover:opacity-100"><X className="h-4 w-4" /></button>}
                </div>
            )}

            <div className="grid grid-cols-1 gap-3 lg:min-h-0 lg:flex-1 lg:grid-cols-2 lg:grid-rows-1">
                {/* ── Find ── */}
                <section className="flex min-h-0 min-w-0 flex-col gap-3">
                    <div className="relative">
                        <ScanBarcode className="pointer-events-none absolute left-4 top-1/2 h-6 w-6 -translate-y-1/2 text-orange-500" />
                        <input
                            ref={scanRef} value={query} onChange={(e) => setQuery(e.target.value)} onKeyDown={onScanKey}
                            placeholder="Scan a barcode, or type part number, car and part, VIN, number plate or engine number…"
                            aria-label="Scan or search part" autoComplete="off" spellCheck={false}
                            className="w-full rounded-xl border-2 border-slate-200 bg-white py-3.5 pl-14 pr-16 text-lg shadow-sm focus:border-orange-500 focus:ring-orange-500"
                        />
                        {queryQty !== 1 && term && (
                            <span className="absolute right-3 top-1/2 -translate-y-1/2 rounded-md bg-orange-100 px-2 py-1 text-xs font-bold text-orange-700">× {queryQty}</span>
                        )}
                    </div>
                    <SearchFilters choices={filterChoices} categories={categories} category={category} onCategory={setCategory} value={filters} onChange={setFilters} />
                    <div className="h-80 overflow-hidden rounded-xl border border-slate-200 bg-white lg:h-auto lg:min-h-0 lg:flex-1">
                        <PartResults
                            term={term} read={read} onSearch={(words) => { setQuery(words); refocus(); }} results={results} loading={loading} highlight={highlight} setHighlight={setHighlight}
                            filtering={filtering} category={category} onClearCategory={() => { setCategory(null); refocus(); }}
                            onAdd={(p) => (customer.is_walk_in ? addPart(p, queryQty) : addByNumber(p.part_number, queryQty))}
                            onUseReplacement={(n) => addByNumber(n, queryQty)}
                            kits={foundKits} onKit={(k) => setKitOpen({ kit_id: k.id, name: k.name, qty: queryQty })}
                            onOrder={can('sales.special-orders.store') ? (p) => router.visit(route('sales.orders.create', { part: p.part_number, customer_id: customer.is_walk_in ? undefined : customer.id })) : undefined}
                            onLost={can('inventory.asked-for.store') ? (p) => setLost(p ? { part: p } : { words: term }) : undefined}
                            topSellers={topSellers} categories={categories}
                            onBrowse={(c) => { setCategory(c); refocus(); }}
                            allowNegative={allowNegative} vatRate={vatRate}
                        />
                    </div>
                </section>

                {/* ── Sale ── */}
                <section className="flex min-h-0 min-w-0 flex-col gap-2">
                    <div className="rounded-xl border border-slate-200 bg-white px-3 py-1.5">
                        <CustomerPicker customer={customer} walkIn={walkInCustomer} onChange={changeCustomer} openRequest={customerOpenRequest} />
                    </div>

                    <div className="flex min-h-0 flex-1 flex-col overflow-hidden rounded-xl border border-slate-200 bg-white">
                        <div className="flex items-center gap-1.5 border-b border-slate-200 bg-slate-50 py-1 pl-3 pr-1.5 text-xs">
                            <span className="mr-auto text-sm font-semibold text-slate-900">{count} line{count === 1 ? '' : 's'} · {fmt(totals.items).replace(/[.,]00$/, '')} item{totals.items === 1 ? '' : 's'}</span>
                            <button type="button" onClick={suspendSale} disabled={count === 0} title={count ? 'Keep this sale for later (F8)' : 'Nothing to hold'} className={saleAction}>
                                <PauseCircle className="h-4 w-4" />Hold <kbd>F8</kbd>
                            </button>
                            <button type="button" onClick={() => setRecallOpen(true)} disabled={suspended.length === 0} title={suspended.length ? 'Open a held sale (F9)' : 'No held sales on this till'} className={saleAction}>
                                <PlayCircle className="h-4 w-4" />Held{suspended.length ? ` (${suspended.length})` : ''} <kbd>F9</kbd>
                            </button>
                            <button type="button" onClick={() => setClearOpen(true)} disabled={count === 0} title={count ? 'Start over (F3)' : 'Nothing to clear'} className={`${saleAction} enabled:hover:text-red-600`}>
                                <Eraser className="h-4 w-4" />Clear <kbd>F3</kbd>
                            </button>
                        </div>
                        <div className="min-h-0 flex-1">
                            <CartPanel kits={kits} onEditKit={setKitOpen} onRemoveKit={(ref) => setKits((prev) => prev.filter((k) => k.ref !== ref))}
                                onKitOldUnit={(ref, v) => setKits((prev) => prev.map((k) => (k.ref === ref ? { ...k, old_unit_in: v } : k)))} onOldUnit={setOldUnit}
                                lines={lines} calc={totals.calc} selected={selected} onSelect={(i) => { setSelected(i); }}
                                onQty={setQty} onDiscount={setDiscount} onRemove={removeLine} onPrice={setLinePrice}
                                maxDiscount={maxDiscount} allowNegative={allowNegative} vatRate={vatRate}
                                suspendedCount={suspended.length} onRecall={() => setRecallOpen(true)} />
                        </div>

                        <div className="flex items-center justify-between gap-3 border-t border-slate-300 bg-slate-50 px-3 py-1.5">
                            <div className="flex flex-wrap gap-x-3 text-xs text-slate-600">
                                <VatOnly amount={totals.vat}><span>Subtotal excl. VAT <span className="tabular-nums">{fmt(totals.subtotal)}</span></span></VatOnly>
                                <VatOnly amount={totals.vat}><span>VAT {vatRate}% <span className="tabular-nums">{fmt(totals.vat)}</span></span></VatOnly>
                                {totals.deposit > 0 && <span>Held for old units <span className="tabular-nums">{fmt(totals.deposit)}</span></span>}
                                {totals.discount > 0 && <span className="text-emerald-700">Discounts (excl.) <span className="tabular-nums">−{fmt(totals.discount)}</span></span>}
                            </div>
                            <div className="flex shrink-0 items-baseline gap-2">
                                <span className="text-sm font-semibold text-slate-700">Total</span>
                                <span className="text-3xl font-extrabold tabular-nums leading-none text-slate-900"><MoneyDisplay amount={totals.total} /></span>
                            </div>
                        </div>
                    </div>

                    {/* Payment: one row, so the sale above it keeps the height */}
                    <div className="grid grid-cols-3 gap-2 sm:grid-cols-[repeat(3,4.75rem)_1fr]">
                        {[['cash', 'Cash', Banknote, 'F5', null], ['card', 'Card', CreditCard, 'F6', null], ['account', 'Account', BookUser, 'F7', accountBlock]].map(([mode, label, Icon, kbd, block]) => (
                            <button key={mode} type="button" onClick={() => openTender(mode)} disabled={!!chargeBlock || !!block} title={chargeBlock ?? block ?? `Pay by ${label.toLowerCase()} (${kbd})`}
                                className="flex h-14 flex-col items-center justify-center rounded-xl border-2 border-slate-300 bg-white text-sm font-semibold leading-tight text-slate-800 enabled:hover:border-orange-500 enabled:hover:text-orange-700">
                                <span className="flex items-center gap-1"><Icon className="h-4 w-4" /><kbd className="font-mono text-xs font-normal text-slate-600">{kbd}</kbd></span>{label}
                            </button>
                        ))}
                        <button type="button" onClick={() => openTender(defaultPaymentMethod)} disabled={!!chargeBlock} title={chargeBlock ?? 'Take payment'}
                            className="col-span-3 inline-flex h-14 items-center justify-center gap-2 rounded-xl bg-orange-700 px-3 text-lg font-semibold text-white shadow-sm hover:bg-orange-800 sm:col-span-1">
                            Take payment
                        </button>
                    </div>
                </section>
            </div>

            {/* Only where there is height to spare: every key is also on its button. */}
            <div className="hidden flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-600 [@media(min-width:1280px)_and_(min-height:850px)]:flex">
                <Keyboard className="h-3.5 w-3.5" />
                {SHORTCUTS.map(([k, label]) => <span key={k}><kbd className="rounded border border-slate-300 bg-white px-1 font-mono text-slate-500">{k}</kbd> {label}</span>)}
            </div>
        </div>
    );

    return (
        <ModuleLayout navConfig={navConfig} title="Counter sale"
            breadcrumbs={[{ label: 'Sell', href: route('modules.show', 'sales') }, { label: 'Counter sale' }]}>
            <Head title="Counter sale" />
            {till}

            <TenderDialog open={!!tenderMode} initialMode={tenderMode} total={totals.total} customer={customer} lines={lines} kits={kits} saleKey={saleKey} maxDiscount={maxDiscount}
                onClose={() => setTenderMode(null)}
                onPosted={() => { setTenderMode(null); resetSale(); tillStore.setCart(branch.id, null); }} />
            <KitDialog kit={kitOpen} customerId={customer.id} vatRate={vatRate} submitLabel={kitOpen?.ref ? 'Save' : 'Add to the sale'} onClose={() => setKitOpen(null)} onDone={keepKit} />
            <LostSaleDialog ask={lost} onClose={() => setLost(null)} onSaved={() => { setLost(null); setQuery(''); flash('Written down. The buyer sees it.'); }} />
            <SaleCompleteDialog sale={sale} onNext={() => { setSale(null); setNotice(null); }} />
            <RecallDialog open={recallOpen} suspended={suspended} onRecall={recallSale} onDiscard={discardSuspended} onClose={() => setRecallOpen(false)} />
            <ConfirmDialog open={clearOpen} title="Clear this sale?" message={`Everything on it (${fmt(totals.total)}) is taken off. Nothing was sold.`}
                confirmLabel="Clear sale" destructive onCancel={() => setClearOpen(false)}
                onConfirm={() => { resetSale(); setClearOpen(false); flash('Sale cleared.'); }} />
        </ModuleLayout>
    );
}
