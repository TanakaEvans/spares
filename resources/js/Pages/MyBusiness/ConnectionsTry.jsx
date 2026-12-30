import { useState } from 'react';
import { Head } from '@inertiajs/react';
import { Play } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import { Field } from '@/Components/MoneyPages';
import { Card, crumbs, input, navConfig, primary, quiet } from '@/Components/MyBusiness';
import Select from '@/Components/Select';

const TRY = [
    ['What may this key do?', 'GET', 'me'],
    ['Parts', 'GET', 'parts?limit=5'],
    ['Stock', 'GET', 'stock?limit=5'],
    ['Prices', 'GET', 'prices?limit=5'],
    ['Customers', 'GET', 'customers?limit=5'],
    ['Orders', 'GET', 'orders?limit=5'],
    ['Invoices', 'GET', 'invoices?limit=5'],
    ['Payments', 'GET', 'payments?limit=5'],
    ['Make an order', 'POST', 'orders', { customer_id: 1, order_number: 'WEB-1001', lines: [{ part_number: 'ABC-123', quantity: 1 }] }],
    ['Record a payment', 'POST', 'payments', { customer_id: 1, method: 'eft', amount: 100, reference: 'Bank 123' }],
];

/** Call the API by hand with a key. The key stays in this page and is not kept. */
export default function ConnectionsTry({ address }) {
    const [key, setKey] = useState('');
    const [pick, setPick] = useState(0);
    const [path, setPath] = useState(TRY[0][2]);
    const [body, setBody] = useState('');
    const [answer, setAnswer] = useState(null);
    const [busy, setBusy] = useState(false);
    const method = TRY[pick][1];
    const writes = method !== 'GET';
    const choose = (i) => { setPick(i); setPath(TRY[i][2]); setBody(TRY[i][3] ? JSON.stringify(TRY[i][3], null, 2) : ''); setAnswer(null); };
    const send = async () => {
        setBusy(true);
        try {
            const r = await fetch(`${address}/${path.replace(/^\/+/, '')}`, { method, credentials: 'omit', headers: { Accept: 'application/json', Authorization: `Bearer ${key.trim()}`, ...(writes && { 'Content-Type': 'application/json', 'Idempotency-Key': `try-${Date.now()}` }) }, body: writes ? body : undefined });
            const text = await r.text();
            let words = text;
            try { words = JSON.stringify(JSON.parse(text), null, 2); } catch { /* shown as it came */ }
            setAnswer({ status: r.status, left: r.headers.get('X-RateLimit-Remaining'), words });
        } catch {
            setAnswer({ status: 0, words: 'No answer.' });
        }
        setBusy(false);
    };
    return (
        <ModuleLayout navConfig={navConfig} title="Try a key" breadcrumbs={crumbs({ label: 'Connections', href: route('my-business.connections.index') }, { label: 'Try a key' })}>
            <Head title="Try a key" />
            <form className="max-w-4xl space-y-5" onSubmit={(e) => { e.preventDefault(); send(); }}>
                <div className="flex flex-wrap items-center justify-between gap-3"><h1 className="text-xl font-semibold text-slate-900">Try a key</h1><a href={route('help.docs.show', 'operations/api.md')} className={quiet}>Guide for programmers</a></div>
                <Card>
                    <div className="space-y-4">
                        <Field label="Key" hint="It is not kept."><input autoFocus autoComplete="off" value={key} onChange={(e) => setKey(e.target.value)} placeholder="sp_…" className={input} /></Field>
                        <Field label="What do you want to try?"><Select value={pick} onChange={(e) => choose(Number(e.target.value))} className={input}>{TRY.map(([name], i) => <option key={name} value={i}>{name}</option>)}</Select></Field>
                        <Field label="Address"><div className="flex items-center gap-2"><span className="text-base font-semibold text-slate-900">{method}</span><input value={path} onChange={(e) => setPath(e.target.value)} className={input} /></div></Field>
                        {writes && <Field label="What is sent"><textarea rows={8} value={body} onChange={(e) => setBody(e.target.value)} className={`${input} py-2 font-mono`} /></Field>}
                        {writes && <p className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-base text-slate-900">This is real. What you make here is in your books.</p>}
                        <button type="submit" disabled={!key || busy} className={primary}><Play className="h-4 w-4" />{busy ? 'Sending…' : 'Send'}</button>
                    </div>
                </Card>
                {answer && <Card title={`Answer: ${answer.status || 'none'}`}><pre className="max-h-[32rem] overflow-auto rounded-lg bg-slate-100 p-3 text-sm text-slate-900">{answer.words}</pre>{answer.left !== null && answer.left !== undefined && <p className="mt-2 text-sm text-slate-700">{answer.left} more calls this minute.</p>}</Card>}
            </form>
        </ModuleLayout>
    );
}
