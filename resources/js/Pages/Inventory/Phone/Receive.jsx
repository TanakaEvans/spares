import { useEffect, useMemo, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/inventory';
import ConfirmDialog from '@/Components/ConfirmDialog';
import Scanner, { HowMany } from '@/Components/Phone/Scanner';
import { Card, input, primary, quiet, useErrors } from '@/Components/MyBusiness';
import FindRows from '@/Components/FindRows';

const read = (name) => { try { return JSON.parse(localStorage.getItem(name)) ?? {}; } catch { return {}; } };

/** Scan what comes out of the box, beside what was ordered. */
export default function Receive({ order, lines }) {
    const errors = useErrors();
    const box = `phone.receive.${order.id}`;
    const [got, setGot] = useState(() => read(box)); // line => how many; stays on the phone until it is saved
    const [open, setOpen] = useState(null);
    const [qty, setQty] = useState('');
    const [said, setSaid] = useState(null);
    const [note, setNote] = useState('');
    const [asking, setAsking] = useState(false);
    const [busy, setBusy] = useState(false);
    useEffect(() => { try { localStorage.setItem(box, JSON.stringify(got)); } catch { /* a phone that keeps nothing still works while the page is open */ } }, [box, got]);
    const codes = useMemo(() => new Map(lines.flatMap((l) => l.codes.map((c) => [c.toLowerCase(), l]))), [lines]);
    const total = lines.filter((l) => Number(got[l.id]) > 0).length;
    const missing = lines.filter((l) => (Number(got[l.id]) || 0) < l.due).length;
    const tooMany = lines.filter((l) => (Number(got[l.id]) || 0) > l.due);

    const hold = (l, more = 0) => { setOpen(l); setQty(String((Number(got[l.id]) || 0) + more)); setSaid(null); };
    const found = (code) => { const l = codes.get(code.toLowerCase()); if (l) hold(l, 1); else { setOpen(null); setSaid(`${code} is not on this order. Put it aside and tell whoever ordered.`); } };
    const keep = () => { setGot({ ...got, [open.id]: Number(qty) || 0 }); setOpen(null); };
    const send = () => router.post(route('purchasing.grns.store', order.id), {
        delivery_note_number: note || null, lines: lines.filter((l) => Number(got[l.id]) > 0).map((l) => ({ po_line_id: l.id, qty_received: Number(got[l.id]), bin_location_id: l.shelf_id })),
    }, { onStart: () => setBusy(true), onFinish: () => { setBusy(false); setAsking(false); }, onSuccess: (page) => { if (!Object.keys(page.props.errors ?? {}).length) localStorage.removeItem(box); } });

    return (
        <ModuleLayout navConfig={navConfig} title={`Receive from ${order.supplier}`} breadcrumbs={[{ label: 'With a phone', href: route('inventory.phone.index') }, { label: order.po_number }]}>
            <Head title={`Receive ${order.po_number}`} />
            <div className="max-w-xl space-y-4">
                {said && <p role="alert" className="rounded-xl border border-amber-300 bg-amber-50 p-4 text-base text-amber-950">{said}</p>}
                {errors.lines && <p role="alert" className="rounded-xl border border-red-300 bg-red-50 p-4 text-base text-red-900">{errors.lines}</p>}
                {!open ? <Scanner onCode={found} label="Part number" busy={busy} /> : (
                    <Card>
                        <p className="font-mono text-xl font-semibold text-slate-900">{open.part_number}</p>
                        <p className="text-base text-slate-800">{open.description}</p>
                        {open.shelf && <p className="text-base text-slate-800">Goes on shelf <b className="font-semibold">{open.shelf}</b></p>}
                        <form className="mt-4 space-y-4" onSubmit={(e) => { e.preventDefault(); keep(); }}>
                            <p className="text-base font-medium text-slate-900">How many {open.unit ? `(${open.unit} of ${open.factor}) ` : ''}came? We wait for {open.due}.</p>
                            <HowMany value={qty} onChange={setQty} label="How many came" />
                            {Number(qty) > open.due && <p className="text-base text-amber-900">That is more than was ordered.</p>}
                            <button disabled={qty === ''} className={`${primary} !min-h-14 w-full text-lg`}>Next part</button>
                            <button type="button" className={`${quiet} w-full`} onClick={() => setOpen(null)}>Not this part</button>
                        </form>
                    </Card>
                )}
                <Card title={`${total} of ${lines.length} parts checked`}>
                    <FindRows><ul className="divide-y divide-slate-200">{lines.map((l) => {
                        const n = Number(got[l.id]) || 0;
                        return <li key={l.id}><button type="button" onClick={() => hold(l)} className="flex min-h-14 w-full items-center justify-between gap-3 py-2 text-left text-base text-slate-900">
                            <span><b className="font-mono font-semibold">{l.part_number}</b><span className="block text-slate-800">{l.description}</span></span>
                            <span className={`shrink-0 font-semibold tabular-nums ${n > l.due ? 'text-amber-900' : n === l.due ? 'text-green-800' : ''}`}>{n} of {l.due}</span></button></li>;
                    })}</ul></FindRows>
                    {!open && <div className="mt-4 space-y-3 border-t border-slate-200 pt-4">
                        <label className="block text-base text-slate-900">Number on their delivery note<input value={note} onChange={(e) => setNote(e.target.value)} className={`${input} mt-1 !min-h-12`} /></label>
                        <button type="button" disabled={busy || total === 0} className={`${primary} !min-h-14 w-full text-lg`} onClick={() => (missing ? setAsking(true) : send())}>{busy ? 'Saving…' : 'Goods received'}</button>
                        {tooMany.length > 0 && <p className="text-base text-slate-800">More came than was ordered. If it cannot be saved here, receive it on the PC, where a supervisor can sign.</p>}
                    </div>}
                </Card>
            </div>
            <ConfirmDialog open={asking} onCancel={() => setAsking(false)} title="Not everything is here" message={`${missing} ${missing === 1 ? 'part is' : 'parts are'} missing or not complete. Save what came? The order stays open for the rest.`} confirmLabel="Save what came" onConfirm={send} />
        </ModuleLayout>
    );
}
