import { useEffect, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Check, Plus } from 'lucide-react';
import MoneyDisplay from '@/Components/MoneyDisplay';
import Select from '@/Components/Select';
import { Card, input, Layout, primary, STOCK, Tag, useBasket } from './kit';

/** Search by words or number, by car, or both together. */
export default function Parts({ makes }) {
    const [ask, setAsk] = useState({ q: '', make: '', model: '', year: '' });
    const [models, setModels] = useState([]);
    const [found, setFound] = useState(null);
    const [error, setError] = useState(null);
    const last = useRef(0);
    const set = (change) => setAsk((a) => ({ ...a, ...change }));
    const enough = ask.q.trim().length > 1 || ask.make;

    useEffect(() => {
        if (!ask.make) { setModels([]); return; }
        window.axios.get(route('models', ask.make)).then(({ data }) => setModels(data)).catch(() => {});
    }, [ask.make]);
    useEffect(() => {
        const turn = ++last.current;
        if (!enough) { setFound(null); return undefined; }
        const timer = setTimeout(async () => {
            try {
                const { data } = await window.axios.get(route('find'), { params: { ...Object.fromEntries(Object.entries(ask).filter(([k, v]) => v !== '' && (k !== 'year' || String(v).length === 4))) } });
                if (turn === last.current) { setFound(data); setError(null); }
            } catch (e) {
                if (e.response?.status === 401) window.location.reload();
                else if (turn === last.current) setError('We could not search just now. Check your internet and try again.');
            }
        }, 300);
        return () => clearTimeout(timer);
    }, [ask, enough]);

    return (
        <Layout title="Find parts" page="parts">
            <Card>
                <label className="block text-base font-medium">What do you need?<input autoFocus value={ask.q} onChange={(e) => set({ q: e.target.value })} placeholder="Part number or name, for example brake pads" className={`${input} mt-1`} /></label>
                {makes.length > 0 && <div className="mt-3 grid gap-3 sm:grid-cols-3">
                    <label className="text-base font-medium">Car<Select value={ask.make} onChange={(e) => set({ make: e.target.value, model: '' })} className={`${input} mt-1`}><option value="">Any car</option>{makes.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</Select></label>
                    <label className="text-base font-medium">Model<Select value={ask.model} disabled={!ask.make} onChange={(e) => set({ model: e.target.value })} className={`${input} mt-1`}><option value="">Any model</option>{models.map((m) => <option key={m.id} value={m.id}>{m.name}{m.year_from ? ` (${m.year_from}–${m.year_to ?? 'now'})` : ''}</option>)}</Select></label>
                    <label className="text-base font-medium">Year<input inputMode="numeric" maxLength={4} disabled={!ask.make} value={ask.year} onChange={(e) => set({ year: e.target.value.replace(/\D/g, '') })} className={`${input} mt-1`} /></label>
                </div>}
            </Card>
            {error && <p role="alert" className="text-base text-red-800">{error}</p>}
            {found && found.parts.length === 0 && <Card><p className="text-base">Nothing found. Try fewer words, or call us: we may be able to get it.</p></Card>}
            {found && found.parts.length > 0 && <Card>
                <ul className="divide-y divide-slate-200">{found.parts.map((p) => <Row key={p.id} part={p} />)}</ul>
                {found.more > 0 && <p className="mt-3 text-base text-slate-800">There are {found.more} more. Type more words to find the right one.</p>}
            </Card>}
        </Layout>
    );
}

function Row({ part }) {
    const { shop } = usePage().props;
    const { basket, put } = useBasket();
    const inBasket = basket[part.id] ?? 0;
    const [qty, setQty] = useState('1');
    const good = Number(qty) > 0 && (part.by_measure || Number.isInteger(Number(qty)));
    return (
        <li className="flex flex-wrap items-center gap-x-6 gap-y-3 py-4">
            <div className="min-w-0 basis-full sm:basis-0 sm:flex-1">
                <p className="font-mono text-base font-semibold">{part.part_number}</p>
                <p className="text-base">{part.description}</p>
                <p className="mt-1 flex flex-wrap items-center gap-2 text-base"><Tag of={STOCK} is={part.stock} />{part.replaced_by && <span>The new number is {part.replaced_by}</span>}</p>
            </div>
            {part.price === null ? <p className="text-base">Call us for the price</p> : <>
                <div className="basis-full text-base sm:basis-auto sm:text-right">
                    <MoneyDisplay amount={part.price_incl} className="text-lg font-semibold" />
                    {shop.vat && <p className="text-slate-800"><MoneyDisplay amount={part.price} /> without VAT</p>}
                    {part.deposit > 0 && <p className="text-slate-800">+ <MoneyDisplay amount={part.deposit} /> until the old one is back</p>}
                </div>
                <form className="flex items-center gap-2" onSubmit={(e) => { e.preventDefault(); if (good) put(part.id, Math.round((inBasket + Number(qty)) * 100) / 100); }}>
                    <input type="number" min="0" step={part.by_measure ? 'any' : 1} inputMode="decimal" value={qty} onFocus={(e) => e.target.select()} onChange={(e) => setQty(e.target.value)} aria-label={`How many ${part.part_number}`} className={`${input} !w-20 text-right`} />
                    <button disabled={!good} className={primary}><Plus className="h-5 w-5" />Add</button>
                </form>
                {inBasket > 0 && <p className="flex basis-full items-center gap-1 text-base font-medium text-green-900 sm:justify-end"><Check className="h-5 w-5" />{inBasket} in your basket</p>}
            </>}
        </li>
    );
}
