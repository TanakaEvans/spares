// The till for when the internet is down. A page of its own: it must open with no server at all,
// so it uses nothing of Inertia, the routes or the login. docs/product/13-selling-offline.md
import { place } from '@/lib/local';
import { useEffect, useMemo, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { Banknote, CheckCircle2, CreditCard, Minus, PauseCircle, PlayCircle, Plus, Printer, Receipt, Search, Trash2, WifiOff } from 'lucide-react';
import { cartTotals, cashSuggestions, fmt, inclPrice, rateOf, parseQuery, qtyFmt, round2, tillStore } from '@/Components/Pos/posMath';
import { allParts, allSales, getMeta, keepSale, newKey, usable } from '@/offline/store';
import { checkPin, people } from '@/offline/pin';
import { printSlip } from '@/offline/slip';

const DAY = 864e5;
const big = 'inline-flex min-h-12 items-center justify-center gap-2 rounded-lg px-5 text-base font-medium disabled:cursor-not-allowed disabled:opacity-50';
const orange = `${big} bg-orange-700 text-white hover:bg-orange-800`;
const plain = `${big} border border-slate-400 bg-white text-slate-900 hover:bg-slate-50`;
const box = 'w-full min-h-12 rounded-lg border border-slate-400 bg-white px-3 text-base';
const squeeze = (s) => String(s ?? '').toLowerCase().replace(/[^a-z0-9]/g, '');

function Stop({ title, children }) {
    return <main className="mx-auto max-w-xl p-6"><div className="rounded-xl border border-slate-300 bg-white p-6"><WifiOff className="h-10 w-10 text-orange-700" /><h1 className="mt-3 text-2xl font-semibold text-slate-900">{title}</h1><div className="mt-2 space-y-4 text-base text-slate-700">{children}</div></div></main>;
}

function SignIn({ onIn }) {
    const [list, setList] = useState(null);
    const [who, setWho] = useState(null);
    const [pin, setPin] = useState('');
    const [said, setSaid] = useState(null);
    const [busy, setBusy] = useState(false);
    useEffect(() => { people().then((p) => { setList(p); if (p.length === 1) setWho(p[0]); }); }, []);
    async function go(e) {
        e.preventDefault(); setBusy(true);
        const r = await checkPin(who.id, pin);
        setBusy(false); setPin('');
        if (r === 'ok') onIn({ id: who.id, name: who.name });
        else setSaid(r === 'locked' ? 'Too many wrong tries. This name works again when the internet is back.' : 'Wrong PIN. Try again.');
    }
    if (!list) return null;
    if (!list.length) return <Stop title="Nobody has a PIN on this PC"><p>A PIN is chosen while there is internet, on the Counter sale screen.</p></Stop>;
    return (
        <Stop title="Who is selling?">
            <div className="flex flex-wrap gap-2">{list.map((p) => <button key={p.id} type="button" aria-pressed={who?.id === p.id} onClick={() => { setWho(p); setSaid(null); }} className={`${plain} aria-pressed:border-orange-700 aria-pressed:bg-orange-50`}>{p.name}</button>)}</div>
            {who && <form onSubmit={go} className="flex flex-wrap items-end gap-3">
                <label className="flex-1"><span className="mb-1 block font-medium text-slate-900">Your 4-digit PIN</span><input autoFocus type="password" inputMode="numeric" autoComplete="off" maxLength={4} value={pin} onChange={(e) => setPin(e.target.value.replace(/\D/g, ''))} className={`${box} text-2xl tracking-widest`} /></label>
                <button disabled={busy || pin.length !== 4} className={orange}>Start</button></form>}
            {said && <p role="alert" className="text-red-700">{said}</p>}
        </Stop>
    );
}

function Pay({ total, shop, onBack, onPaid }) {
    const [how, setHow] = useState('cash');
    const [given, setGiven] = useState('');
    const [ref, setRef] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);
    const cash = given === '' ? total : Number(given);
    const short = how === 'cash' && cash < total - 0.001;
    async function done(e) {
        e.preventDefault();
        if (busy || short) return;
        setBusy(true);
        try { await onPaid({ method: how, amount: total, tendered: how === 'cash' ? round2(cash) : null, reference: ref || null }); }
        catch { setError('This PC could not save the sale. Do not hand over the goods. Write it down and ask for help.'); setBusy(false); }
    }
    return (
        <form onSubmit={done} className="space-y-4">
            <p className="text-lg text-slate-700">To pay <strong className="block text-4xl text-slate-900">{shop.currency}{fmt(total)}</strong></p>
            <div className="grid grid-cols-2 gap-2">{[['cash', 'Cash', Banknote], ['card', 'Card machine', CreditCard]].map(([k, l, I]) => <button key={k} type="button" aria-pressed={how === k} onClick={() => setHow(k)} className={`${plain} aria-pressed:border-orange-700 aria-pressed:bg-orange-50`}><I className="h-5 w-5" />{l}</button>)}</div>
            {how === 'cash' ? <>
                <label className="block"><span className="mb-1 block font-medium text-slate-900">Cash received</span><input autoFocus type="number" min="0" step="0.01" value={given} placeholder={fmt(total)} onChange={(e) => setGiven(e.target.value)} className={`${box} text-right text-2xl font-semibold`} /></label>
                <div className="flex flex-wrap gap-2">{cashSuggestions(total).map((v) => <button key={v} type="button" onClick={() => setGiven(String(v))} className={plain}>{fmt(v)}</button>)}</div>
                <p className={`text-xl font-semibold ${short ? 'text-red-700' : 'text-slate-900'}`}>{short ? `Short by ${shop.currency}${fmt(total - cash)}` : `Change ${shop.currency}${fmt(cash - total)}`}</p>
            </> : <label className="block"><span className="mb-1 block font-medium text-slate-900">Number on the card slip</span><input autoFocus value={ref} maxLength={100} onChange={(e) => setRef(e.target.value)} className={box} /></label>}
            {total > shop.full_invoice_over && <p className="rounded-lg bg-amber-50 p-3 text-amber-900">Does the customer claim VAT? Write their name and address on the slip. Print the full invoice when the internet is back.</p>}
            {error && <p role="alert" className="text-red-700">{error}</p>}
            <div className="flex gap-2"><button disabled={busy || short} className={`${orange} flex-1`}>Complete sale</button><button type="button" onClick={onBack} className={plain}>Back</button></div>
        </form>
    );
}

function Till({ shop, parts, user }) {
    const branch = shop.till.branch_id;
    const [sales, setSales] = useState([]);
    const [cart, setCart] = useState(() => {
        const live = tillStore.cart(branch);
        return { key: live?.key ?? newKey(), lines: (live?.lines ?? []).filter((l) => l.unit_price > 0) };
    });
    const [query, setQuery] = useState('');
    const [step, setStep] = useState('sell'); // sell | pay | done | list
    const [said, setSaid] = useState(null);
    const [last, setLast] = useState(null);
    const [held, setHeld] = useState(() => tillStore.suspended(branch));
    const [back, setBack] = useState(false);
    const scan = useRef(null);
    const { lines } = cart;
    const setLines = (next) => setCart((c) => ({ ...c, lines: next }));
    const totals = cartTotals(lines, shop.vat_rate);
    const { qty, term } = parseQuery(query);

    useEffect(() => { allSales().then(setSales); }, []);
    useEffect(() => { tillStore.setCart(branch, lines.length ? { ...(tillStore.cart(branch) ?? {}), key: cart.key, lines } : null); }, [cart]);
    useEffect(() => { if (step === 'sell') scan.current?.focus(); }, [step]);
    useEffect(() => {
        const look = () => fetch('/up', { cache: 'no-store' }).then((r) => setBack(r.ok), () => setBack(false));
        look(); const t = setInterval(look, 15000);
        return () => clearInterval(t);
    }, []);

    const index = useMemo(() => parts.map((p) => ({ p, text: `${p.number} ${p.name} ${p.codes.join(' ')}`.toLowerCase(), codes: [p.number, ...p.codes].map(squeeze) })), [parts]);
    const byId = useMemo(() => new Map(parts.map((p) => [p.id, p])), [parts]);
    const sold = useMemo(() => { const m = new Map(); sales.forEach((s) => s.lines.forEach((l) => m.set(l.part_id, (m.get(l.part_id) ?? 0) + l.qty))); return m; }, [sales]);
    const left = (p) => round2(p.stock - (sold.get(p.id) ?? 0));
    const found = useMemo(() => {
        if (term.length < 2) return [];
        const words = term.toLowerCase().split(/\s+/); const near = squeeze(term);
        return index.filter((i) => words.every((w) => i.text.includes(w)) || (near.length > 2 && i.codes.some((c) => c.includes(near)))).map((i) => i.p).sort((a, b) => (left(b) > 0) - (left(a) > 0)).slice(0, 40);
    }, [term, index, sold]);

    function add(p, n = 1) {
        if (p.price === null || p.discount === null) { setSaid(`${p.number} has no price a cashier may use. It can be sold when the internet is back.`); return; }
        const i = lines.findIndex((l) => l.part_id === p.id);
        const next = round2((i >= 0 ? lines[i].qty : 0) + n);
        setLines(i >= 0 ? lines.map((l, x) => (x === i ? { ...l, qty: next } : l)) : [...lines, { part_id: p.id, part_number: p.number, description: p.name, bin: p.bin, deposit: p.deposit || 0, qty: next, vat_type: p.vat_type, unit_price: p.price, discount_pct: 0, priced: true, available: left(p), on_hand: left(p) }]);
        setSaid(next > left(p) ? `${p.number}: the system knew of ${qtyFmt(Math.max(0, left(p)))}. Sell it only if you have it in your hand.` : null);
        setQuery(''); scan.current?.focus();
    }
    function enter(e) {
        if (e.key !== 'Enter' || term.length < 2) return;
        const near = squeeze(term);
        const exact = index.filter((i) => i.codes.includes(near));
        if (exact.length === 1) add(exact[0].p, qty);
        else if (found.length === 1) add(found[0], qty);
        else setSaid(found.length ? 'More than one part. Choose from the list.' : `Nothing found for ${term}.`);
    }
    const most = (l) => byId.get(l.part_id)?.discount ?? 0;
    const change = (i, more) => setLines(lines.map((l, x) => (x === i ? { ...l, ...more } : l)));
    const tooMuch = lines.find((l) => (l.discount_pct || 0) > most(l));
    const wrong = lines.some((l) => !(l.qty > 0));

    async function paid(payment) {
        const sale = await keepSale({
            key: cart.key, at: new Date().toISOString(), seller_id: user.id, seller: user.name, customer_id: shop.customer_id, vat_rate: shop.vat_rate, total: totals.total, payments: [payment],
            lines: lines.map((l, i) => ({ part_id: l.part_id, part_number: l.part_number, description: l.description, qty: l.qty, unit_price: round2(l.unit_price), discount_pct: l.discount_pct || 0, excl: totals.calc[i].excl, vat: totals.calc[i].vat })),
        });
        setSales(await allSales()); setLast(sale); setCart({ key: newKey(), lines: [] }); setSaid(null); setStep('done');
        printSlip(sale, shop);
    }
    function hold() {
        const next = [{ id: Date.now(), at: new Date().toISOString(), customer: { id: shop.customer_id, name: 'Cash Customer', is_walk_in: true }, lines, total: totals.total }, ...tillStore.suspended(branch)].slice(0, 20);
        tillStore.setSuspended(branch, next); setHeld(next); setCart({ key: newKey(), lines: [] });
    }
    function open(h) {
        const next = held.filter((x) => x.id !== h.id);
        tillStore.setSuspended(branch, next); setHeld(next); setCart({ key: newKey(), lines: h.lines.filter((l) => l.unit_price > 0) }); setStep('sell');
    }
    const sum = (m) => sales.reduce((t, s) => t + s.payments.filter((p) => p.method === m).reduce((a, p) => a + p.amount, 0), 0);
    const change_ = last ? Math.max(0, (last.payments[0].tendered ?? 0) - last.payments[0].amount) : 0;

    return (
        <div className="min-h-screen bg-slate-100">
            <header className={`flex flex-wrap items-center gap-x-6 gap-y-2 px-4 py-3 text-white ${back ? 'bg-green-800' : 'bg-slate-900'}`}>
                <WifiOff className="h-6 w-6" /><strong className="text-lg">{back ? 'The internet is back' : 'No internet. You can keep selling.'}</strong>
                <span className="text-base text-slate-100">{shop.till.name}, {user.name}</span>
                <button type="button" onClick={() => setStep(step === 'list' ? 'sell' : 'list')} className="ml-auto inline-flex min-h-11 items-center gap-2 rounded-lg border border-white/60 px-4 text-base font-medium"><Receipt className="h-5 w-5" />{step === 'list' ? 'Back to selling' : `${sales.length} waiting to be sent`}</button>
                {back && <a href="/sales/pos" className="inline-flex min-h-11 items-center rounded-lg bg-white px-4 text-base font-semibold text-green-900">Go to the normal till</a>}
            </header>
            <main className="mx-auto grid max-w-6xl gap-5 p-4 lg:grid-cols-2">
                {step === 'list' && <section className="rounded-xl border border-slate-300 bg-white p-5 lg:col-span-2">
                    <h1 className="text-xl font-semibold text-slate-900">Sold on this PC, waiting for the internet</h1>
                    <p className="mt-1 text-base text-slate-700">Cash <strong>{shop.currency}{fmt(sum('cash'))}</strong>, card <strong>{shop.currency}{fmt(sum('card'))}</strong>. They are sent by themselves. Do not clear this browser before that.</p>
                    <ul className="mt-3 divide-y divide-slate-200">{[...sales].sort((a, b) => b.at.localeCompare(a.at)).map((s) => <li key={s.key} className="flex flex-wrap items-center gap-4 py-2 text-base"><span className="flex-1 font-medium">{s.number}<span className="block text-sm font-normal text-slate-600">{new Date(s.at).toLocaleString(place())}, {s.seller}</span></span><span>{shop.currency}{fmt(s.total)}</span><button type="button" onClick={() => printSlip(s, shop)} className={plain}><Printer className="h-5 w-5" />Slip</button></li>)}</ul>
                    {held.length > 0 && <><h2 className="mt-5 text-lg font-semibold">On hold</h2><ul className="divide-y divide-slate-200">{held.map((h) => <li key={h.id} className="flex items-center gap-4 py-2 text-base"><span className="flex-1">{h.lines.map((l) => l.part_number).join(', ')}</span><span>{shop.currency}{fmt(h.total)}</span><button type="button" disabled={lines.length > 0} onClick={() => open(h)} className={plain}><PlayCircle className="h-5 w-5" />Open</button></li>)}</ul></>}
                </section>}
                {step === 'done' && last && <section className="rounded-xl border border-slate-300 bg-white p-6 text-center lg:col-span-2">
                    <CheckCircle2 className="mx-auto h-12 w-12 text-green-700" /><h1 className="mt-2 text-2xl font-semibold text-slate-900">Sold. {last.number}</h1>
                    {change_ > 0 && <p className="mt-3 text-lg">Give change <strong className="block text-5xl">{shop.currency}{fmt(change_)}</strong></p>}
                    <div className="mt-5 flex flex-wrap justify-center gap-3"><button type="button" autoFocus onClick={() => setStep('sell')} className={orange}>Next customer</button><button type="button" onClick={() => printSlip(last, shop)} className={plain}><Printer className="h-5 w-5" />Print the slip again</button></div>
                </section>}
                {(step === 'sell' || step === 'pay') && <>
                    <section className="space-y-3">
                        <label className="relative block"><Search className="absolute left-3 top-3.5 h-5 w-5 text-slate-600" /><input ref={scan} aria-label="Scan or search part" value={query} onChange={(e) => setQuery(e.target.value)} onKeyDown={enter} placeholder="Scan, or type a part" className={`${box} pl-10 text-lg`} disabled={step === 'pay'} /></label>
                        {said && <p role="status" className="rounded-lg bg-amber-50 px-4 py-3 text-base text-amber-900">{said}</p>}
                        {found.length > 0 && <ul className="max-h-[65vh] divide-y divide-slate-200 overflow-y-auto rounded-xl border border-slate-300 bg-white">{found.map((p) => <li key={p.id}><button type="button" onClick={() => add(p, qty)} className="flex w-full items-center gap-3 px-4 py-3 text-left hover:bg-orange-50"><span className="min-w-0 flex-1 text-base"><strong>{p.number}</strong><span className="block text-slate-700">{p.name}</span><span className="text-sm text-slate-600">{left(p) > 0 ? `${qtyFmt(left(p))} in stock` : 'None in stock'}{p.bin && `, shelf ${p.bin}`}</span></span><span className="text-lg font-semibold">{p.price === null ? 'No price' : `${shop.currency}${fmt(inclPrice(p.price, rateOf(p, shop.vat_rate)))}`}</span></button></li>)}</ul>}
                        {!found.length && !said && <p className="text-base text-slate-600">Prices of {new Date(shop.at).toLocaleString(place(), { weekday: 'long', hour: '2-digit', minute: '2-digit' })}. Cash and card only. Account sales, returns and orders wait for the internet.</p>}
                    </section>
                    <section className="rounded-xl border border-slate-300 bg-white p-5">
                        {step === 'pay' ? <Pay total={totals.total} shop={shop} onBack={() => setStep('sell')} onPaid={paid} /> : <>
                            <h1 className="text-xl font-semibold text-slate-900">This sale</h1>
                            {lines.length === 0 ? <p className="mt-2 text-base text-slate-600">Nothing yet.</p> : <ul className="divide-y divide-slate-200">{lines.map((l, i) => <li key={l.part_id} className="flex flex-wrap items-center gap-x-3 gap-y-2 py-3">
                                <span className="min-w-0 flex-1 basis-40 text-base"><strong>{l.part_number}</strong><span className="block text-sm text-slate-600">{l.description}</span>{l.deposit > 0 && <span className="block text-sm font-medium text-amber-900">Take the old unit now. A deposit ({shop.currency}{fmt(l.deposit)}) can only be taken when the internet is back.</span>}</span>
                                <span className="inline-flex items-center"><button type="button" aria-label="One less" disabled={l.qty <= 1} onClick={() => change(i, { qty: round2(l.qty - 1) })} className={`${plain} !px-3`}><Minus className="h-5 w-5" /></button><input aria-label={`How many ${l.part_number}`} type="number" min="0" step="1" value={l.qty} onChange={(e) => change(i, { qty: Number(e.target.value) })} className="mx-1 min-h-12 w-16 rounded-lg border border-slate-400 text-center text-lg" /><button type="button" aria-label="One more" onClick={() => change(i, { qty: round2(l.qty + 1) })} className={`${plain} !px-3`}><Plus className="h-5 w-5" /></button></span>
                                {(most(l) > 0 || l.discount_pct > 0) && <label className="text-sm text-slate-700">Discount % <input type="number" min="0" max={most(l)} step="1" value={l.discount_pct} onChange={(e) => change(i, { discount_pct: Math.max(0, Number(e.target.value) || 0) })} className="ml-1 min-h-12 w-16 rounded-lg border border-slate-400 text-center" /></label>}
                                <span className="w-24 text-right text-lg font-semibold">{fmt(totals.calc[i].incl)}</span><button type="button" aria-label={`Remove ${l.part_number}`} onClick={() => setLines(lines.filter((_, x) => x !== i))} className="min-h-12 px-2 text-slate-600 hover:text-red-700"><Trash2 className="h-5 w-5" /></button></li>)}</ul>}
                            {tooMuch && <p role="alert" className="mt-2 text-base text-red-700">{tooMuch.part_number}: at most {most(tooMuch)}% discount without a supervisor.</p>}
                            <p className="mt-4 flex items-baseline justify-between border-t border-slate-300 pt-4 text-lg">Total<strong className="text-4xl text-slate-900">{shop.currency}{fmt(totals.total)}</strong></p>
                            <div className="mt-4 flex gap-2"><button type="button" disabled={!lines.length || !!tooMuch || wrong || totals.total <= 0} onClick={() => setStep('pay')} className={`${orange} flex-1 text-lg`}>Take payment</button><button type="button" disabled={!lines.length} onClick={hold} className={plain}><PauseCircle className="h-5 w-5" />Hold</button></div>
                        </>}
                    </section>
                </>}
            </main>
        </div>
    );
}

function App() {
    const [state, setState] = useState(null);
    const [user, setUser] = useState(() => { try { return JSON.parse(sessionStorage.getItem('till.user')); } catch { return null; } });
    useEffect(() => {
        if (!usable) { setState({}); return; }
        Promise.all([getMeta('till'), getMeta('shop'), allParts(), getMeta('stopped')]).then(([till, shop, parts, stopped]) => setState({ till, shop, parts, stopped }), () => setState({}));
    }, []);
    const enter = (u) => { sessionStorage.setItem('till.user', JSON.stringify(u)); setUser(u); };
    if (!state) return null;
    const again = <button type="button" onClick={() => location.reload()} className={orange}>Try again</button>;
    if (!state.till || !state.shop) return <Stop title="No internet"><p>This PC was not set up to sell without internet. Check the cable or the router.</p>{again}</Stop>;
    if (state.stopped) return <Stop title="This till was stopped"><p>A manager stopped it. It needs the internet to sell.</p>{again}</Stop>;
    if (Date.now() < state.shop.at - 36e5) return <Stop title="The clock of this PC is wrong"><p>Set the right date and time in Windows, then try again.</p>{again}</Stop>;
    if (Date.now() - state.shop.at > state.shop.days * DAY) return <Stop title="The prices on this PC are too old"><p>They are from {new Date(state.shop.at).toLocaleDateString(place())}. Connect to the internet once, then you can sell again. Sales already made are safe.</p>{again}</Stop>;
    if (!user) return <SignIn onIn={enter} />;
    return <Till shop={state.shop} parts={state.parts} user={user} />;
}

createRoot(document.getElementById('till')).render(<App />);
