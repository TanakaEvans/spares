import { useCallback, useEffect, useState } from 'react';
import { Head } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/inventory';
import Scanner, { HowMany } from '@/Components/Phone/Scanner';
import { Card, input, primary, quiet } from '@/Components/MyBusiness';
import Select from '@/Components/Select';
import FindRows from '@/Components/FindRows';
import { place } from '@/lib/local';

const clock = (at) => new Date(at).toLocaleTimeString(place(), { hour: '2-digit', minute: '2-digit' });
const newKey = () => Array.from(crypto.getRandomValues(new Uint8Array(12)), (b) => b.toString(16).padStart(2, '0')).join('');
const why = (e) => (e.response ? e.response.data?.message ?? 'That did not work. Try again.' : 'No connection. This is not saved yet. Try again in a moment.');

/** Count one part after the other, shelf by shelf. */
export default function Count({ take, shelves }) {
    const [shelf, setShelf] = useState('');
    const [left, setLeft] = useState(null);
    const [part, setPart] = useState(null); // the part in the hand
    const [qty, setQty] = useState('');
    const [key, setKey] = useState(null);
    const [others, setOthers] = useState(null); // what somebody counted here already
    const [unknown, setUnknown] = useState(null); // { code, matches }
    const [last, setLast] = useState(null);
    const [error, setError] = useState(null);
    const [busy, setBusy] = useState(false);

    const refresh = useCallback(() => window.axios.get(route('inventory.phone.left', take.id), { params: { shelf } }).then(({ data }) => setLeft(data)).catch(() => {}), [take.id, shelf]);
    useEffect(() => { refresh(); }, [refresh]);

    const hold = (p) => { setPart(p); setQty(''); setKey(newKey()); setOthers(null); setUnknown(null); setLast(null); };
    async function find(code, remember = null) {
        setBusy(true); setError(null); setLast(null);
        try {
            const { data } = await window.axios.get(route('inventory.phone.find', take.id), { params: { code } });
            if (data.shelf) { setShelf(data.shelf); setUnknown(null); }
            else if (data.part) hold({ ...data.part, remember });
            else setUnknown({ code, matches: data.matches });
        } catch (e) { setError(why(e)); }
        setBusy(false);
    }
    async function save(how = 'new') {
        setBusy(true); setError(null);
        try {
            if (part.remember) await window.axios.post(route('inventory.phone.remember'), { part_id: part.id, code: part.remember }).then(() => setPart((p) => ({ ...p, remember: null })));
            const { data } = await window.axios.post(route('inventory.phone.save', take.id), { part_id: part.id, shelf: shelf || null, qty, how, after: others?.at(-1)?.id ?? null, key });
            setLast({ part, qty, total: data.total, id: data.count }); setPart(null); setOthers(null); refresh();
        } catch (e) {
            if (e.response?.status === 409) setOthers(e.response.data.counted);
            else setError(why(e));
        }
        setBusy(false);
    }
    async function takeBack() {
        setBusy(true);
        try { await window.axios.delete(route('inventory.phone.take-back', [take.id, last.id])); setLast(null); refresh(); } catch (e) { setError(why(e)); }
        setBusy(false);
    }

    return (
        <ModuleLayout navConfig={navConfig} title={`Count ${take.take_number}`} breadcrumbs={[{ label: 'With a phone', href: route('inventory.phone.index') }, { label: take.take_number }]}>
            <Head title={`Count ${take.take_number}`} />
            <div className="max-w-xl space-y-4">
                {shelves.length > 0 && !part && <label className="block text-base font-medium text-slate-900">Which shelf?
                    <Select value={shelf} onChange={(e) => setShelf(e.target.value)} className={`${input} mt-1 !min-h-12`}><option value="">All shelves together</option>{shelves.map((s) => <option key={s}>{s}</option>)}</Select></label>}

                {last && <div role="status" className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-green-300 bg-green-50 p-4 text-base text-green-950">
                    <span><b className="font-semibold">{last.part.part_number}: {last.qty}</b> saved.{Number(last.qty) !== last.total && ` Together ${last.total}.`}</span>
                    <button type="button" disabled={busy} className={quiet} onClick={takeBack}>Take back</button></div>}
                {error && <p role="alert" className="rounded-xl border border-red-300 bg-red-50 p-4 text-base text-red-900">{error}</p>}

                {!part ? <Scanner onCode={find} busy={busy} label="Part number, name or shelf" /> : (
                    <Card>
                        <p className="font-mono text-xl font-semibold text-slate-900">{part.part_number}</p>
                        <p className="text-base text-slate-800">{part.description}</p>
                        {part.shelf && shelf && part.shelf !== shelf && <p className="mt-1 text-base text-amber-900">This part usually lies on {part.shelf}.</p>}
                        {part.remember && <p className="mt-1 text-base text-slate-800">Code {part.remember} is remembered for this part.</p>}
                        {others ? (
                            <div className="mt-4 space-y-3">
                                <p className="text-base font-semibold text-slate-900">Counted here already:</p>
                                <ul className="text-base text-slate-900">{others.map((o) => <li key={o.id}>{o.by ?? 'Somebody'}: <b className="font-semibold">{o.qty}</b>{o.shelf ? ` on ${o.shelf}` : ''}, {clock(o.at)}</li>)}</ul>
                                <p className="text-base text-slate-900">You counted <b className="font-semibold">{qty}</b>. What is right?</p>
                                <button type="button" disabled={busy} className={`${primary} !min-h-14 w-full`} onClick={() => save('add')}>I counted other ones: add mine</button>
                                <button type="button" disabled={busy} className={`${quiet} !min-h-14 w-full`} onClick={() => save('replace')}>The same ones: mine is right</button>
                                <button type="button" disabled={busy} className={`${quiet} !min-h-14 w-full`} onClick={() => setPart(null)}>Theirs is right</button>
                            </div>
                        ) : (
                            <form className="mt-4 space-y-4" onSubmit={(e) => { e.preventDefault(); if (qty !== '') save(); }}>
                                <p className="text-base font-medium text-slate-900">How many are {shelf ? `on ${shelf}` : 'there'}?</p>
                                <HowMany value={qty} onChange={setQty} label="How many" />
                                <button disabled={busy || qty === ''} className={`${primary} !min-h-14 w-full text-lg`}>{busy ? 'Saving…' : 'Save'}</button>
                                <button type="button" className={`${quiet} w-full`} onClick={() => setPart(null)}>Not this part</button>
                            </form>
                        )}
                    </Card>
                )}

                {unknown && !part && <Card title="We do not know this code">
                    <p className="font-mono text-base text-slate-900">{unknown.code}</p>
                    {unknown.matches.length > 0 ? <><p className="mt-2 text-base text-slate-800">Is it one of these?</p>
                        <ul className="divide-y divide-slate-200">{unknown.matches.map((m) => <li key={m.id}><button type="button" className="min-h-14 w-full py-2 text-left text-base text-slate-900" onClick={() => find(m.part_number)}><b className="font-mono font-semibold">{m.part_number}</b><span className="block">{m.description}</span></button></li>)}</ul></>
                        : <Tie code={unknown.code} onPart={(number) => find(number, unknown.code)} />}
                </Card>}

                {!part && left && <Card title={left.left === 0 ? 'Everything here is counted' : `Still to count${shelf ? ` on ${shelf}` : ''}: ${left.left}`}>
                    <FindRows><ul className="divide-y divide-slate-200">{left.parts.map((p) => <li key={p.id}><button type="button" disabled={busy} className="min-h-14 w-full py-2 text-left text-base text-slate-900" onClick={() => find(p.part_number)}><b className="font-mono font-semibold">{p.part_number}</b><span className="block text-slate-800">{p.description}</span></button></li>)}</ul></FindRows>
                    {left.left > left.parts.length && <p className="mt-2 text-base text-slate-700">and {left.left - left.parts.length} more</p>}
                </Card>}
            </div>
        </ModuleLayout>
    );
}

/** The code on the box is new to us: say once which part it is. */
function Tie({ code, onPart }) {
    const [number, setNumber] = useState('');
    return (
        <form className="mt-2 space-y-3" onSubmit={(e) => { e.preventDefault(); if (number.trim()) onPart(number.trim()); }}>
            <label className="block text-base text-slate-900">Which part is it? Type our part number, and code {code} is remembered.<input value={number} onChange={(e) => setNumber(e.target.value)} className={`${input} mt-1 !min-h-12`} /></label>
            <button disabled={!number.trim()} className={quiet}>It is this part</button>
        </form>
    );
}
