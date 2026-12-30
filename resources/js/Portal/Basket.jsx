import { useEffect, useRef, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { Card, input, Layout, primary, quiet, STOCK, Tag, useBasket, useErrors } from './kit';

const round = (n) => Math.round((n + Number.EPSILON) * 100) / 100;
const newKey = () => Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join('');

export default function Basket({ needsNumber, onHold }) {
    const { shop } = usePage().props;
    const errors = useErrors();
    const { basket, put, clear, count } = useBasket();
    const [parts, setParts] = useState(null);
    const [number, setNumber] = useState('');
    const [note, setNote] = useState('');
    const [busy, setBusy] = useState(false);
    const key = useRef(newKey()); // the same order pressed twice is one order

    const load = () => window.axios.post(route('prices'), { ids: Object.keys(basket).map(Number) }).then(({ data }) => {
        setParts(data.parts);
        Object.keys(basket).filter((id) => !data.parts.some((p) => String(p.id) === id)).forEach((id) => put(id, 0)); // not sold any more
    }).catch(() => setParts([]));
    useEffect(() => { load(); }, []);

    const lines = (parts ?? []).filter((p) => basket[p.id] && p.price !== null);
    // The server adds up, so the total here is the total of the order.
    const [total, setTotal] = useState(null);
    useEffect(() => {
        if (!lines.length) { setTotal(null); return undefined; }
        const timer = setTimeout(() => window.axios.post(route('total'), { lines: lines.map((p) => ({ part_id: p.id, qty: basket[p.id] })) }).then(({ data }) => setTotal(data)).catch(() => setTotal(null)), 250);
        return () => clearTimeout(timer);
    }, [parts, basket]);

    const send = () => router.post(route('order'), { lines: lines.map((p) => ({ part_id: p.id, qty: basket[p.id] })), total: total.total, key: key.current, order_number: number || null, note: note || null }, {
        onStart: () => setBusy(true), onFinish: () => setBusy(false),
        onError: () => { key.current = newKey(); load(); }, onSuccess: () => clear(),
    });

    if (count === 0) return <Layout title="Your basket" page="basket"><Card><p className="text-base">Your basket is empty.</p><Link href={route('parts')} className={`${primary} mt-3`}>Find parts</Link></Card></Layout>;
    return (
        <Layout title="Your basket" page="basket">
            {errors.order && <p role="alert" className="rounded-xl border border-red-300 bg-red-50 p-4 text-base text-red-900">{errors.order}</p>}
            <Card>
                {parts === null && <p className="text-base">Looking up the prices…</p>}
                <ul className="divide-y divide-slate-200">{lines.map((p) => (
                    <li key={p.id} className="flex flex-wrap items-center gap-x-6 gap-y-2 py-3 text-base">
                        <div className="min-w-0 basis-full sm:basis-0 sm:flex-1"><p className="font-mono font-semibold">{p.part_number}</p><p>{p.description}</p><Tag of={STOCK} is={p.stock} /></div>
                        <label className="flex items-center gap-2">How many<input type="number" min="0" step={p.by_measure ? 'any' : 1} inputMode="decimal" value={basket[p.id]} onChange={(e) => Number(e.target.value) > 0 && put(p.id, Number(e.target.value))} className={`${input} !w-24 text-right`} /></label>
                        <span className="min-w-28 text-right"><MoneyDisplay amount={round(p.price_incl * basket[p.id])} className="font-semibold" /></span>
                        <button type="button" onClick={() => put(p.id, 0)} aria-label={`Take ${p.part_number} out`} className={quiet}><Trash2 className="h-5 w-5" /></button>
                    </li>
                ))}</ul>
                {total && <dl className="mt-3 space-y-1 border-t border-slate-300 pt-3 text-right text-base">
                    {shop.vat && <><div><dt className="inline">Without VAT: </dt><dd className="inline"><MoneyDisplay amount={total.subtotal} /></dd></div><div><dt className="inline">VAT: </dt><dd className="inline"><MoneyDisplay amount={total.vat} /></dd></div></>}
                    {total.deposits > 0 && <div><dt className="inline">Deposit until the old parts are back: </dt><dd className="inline"><MoneyDisplay amount={total.deposits} /></dd></div>}
                    <div className="text-xl font-semibold"><dt className="inline">Total: </dt><dd className="inline"><MoneyDisplay amount={total.total} /></dd></div>
                </dl>}
            </Card>
            <Card>
                {onHold ? <p className="text-base">Your account is on hold, so we cannot take orders here. Please call us.</p> : (
                    <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); send(); }}>
                        <label className="block text-base font-medium">Your order number{needsNumber ? '' : ' (if you have one)'}<input value={number} required={needsNumber} maxLength={50} onChange={(e) => setNumber(e.target.value)} className={`${input} mt-1`} /></label>
                        <label className="block text-base font-medium">Anything we should know?<textarea value={note} rows={2} maxLength={500} onChange={(e) => setNote(e.target.value)} placeholder="For example: we collect at 3 o’clock" className={`${input} mt-1 py-2`} /></label>
                        <button disabled={busy || !total} className={`${primary} w-full sm:w-auto`}>{busy ? 'Sending…' : 'Send the order'}</button>
                        <p className="text-base text-slate-800">We look at it and confirm it. You see the answer under Orders.</p>
                    </form>)}
            </Card>
        </Layout>
    );
}
