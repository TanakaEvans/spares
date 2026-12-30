import { useEffect, useRef, useState } from 'react';
import { Search, UserPlus, UserRound, X } from 'lucide-react';
import QuickCustomer from '@/Components/QuickCustomer';
import { useCan } from '@/lib/can';

/** Find a customer, or add one on the spot. `value` is {id, name, …} or null. */
export default function CustomerSearch({ value, onChange, lookupRoute = 'workshop.vehicles.customer-lookup' }) {
    const { can } = useCan();
    const [query, setQuery] = useState('');
    const [results, setResults] = useState(null);
    const [adding, setAdding] = useState(false);
    const timer = useRef(null);

    useEffect(() => {
        clearTimeout(timer.current);
        if (query.trim().length < 2) { setResults(null); return undefined; }
        timer.current = setTimeout(async () => {
            try { setResults((await window.axios.get(route(lookupRoute, { q: query }))).data.customers ?? []); } catch { /* keep the last list */ }
        }, 200);
        return () => clearTimeout(timer.current);
    }, [query, lookupRoute]);

    function choose(c) { onChange(c); setQuery(''); setResults(null); setAdding(false); }

    if (value) {
        return (
            <div className="flex items-center justify-between rounded-lg border border-slate-300 px-3 py-2">
                <span className="flex items-center gap-2 text-sm text-slate-800"><UserRound className="h-4 w-4 text-slate-600" />{value.name} <span className="text-slate-600">{value.customer_number}</span></span>
                <button type="button" onClick={() => onChange(null)} className="flex items-center gap-1 rounded px-2 py-1 text-sm text-slate-600 hover:bg-slate-100"><X className="h-4 w-4" />Change</button>
            </div>
        );
    }
    if (adding) return <div className="rounded-lg border border-slate-300 p-2"><QuickCustomer initial={query} onAdded={choose} onCancel={() => setAdding(false)} /></div>;

    return (
        <div>
            <div className="relative">
                <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-600" />
                <input value={query} onChange={(e) => setQuery(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') e.preventDefault(); }}
                    placeholder="Type the customer's name or phone" aria-label="Find a customer"
                    className="w-full rounded-lg border border-slate-300 py-2 pl-9 pr-3 text-sm" />
            </div>
            {results && (
                <ul className="mt-1 overflow-hidden rounded-lg border border-slate-200 bg-white">
                    {results.map((c) => (
                        <li key={c.id}><button type="button" onClick={() => choose(c)} className="w-full px-3 py-2.5 text-left text-sm hover:bg-orange-50">{c.name} <span className="text-slate-600">{c.customer_number}</span></button></li>
                    ))}
                    {results.length === 0 && <li className="px-3 py-2.5 text-sm text-slate-600">No customer with that name.</li>}
                </ul>
            )}
            {can('customers.store') && (
                <button type="button" onClick={() => setAdding(true)} className="mt-2 inline-flex items-center gap-1.5 rounded-lg px-2 py-1.5 text-sm font-semibold text-orange-700 hover:bg-orange-50">
                    <UserPlus className="h-4 w-4" />Add a new customer
                </button>
            )}
        </div>
    );
}
