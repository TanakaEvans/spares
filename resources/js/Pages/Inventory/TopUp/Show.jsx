import { useState } from 'react';
import { router } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/inventory';
import ConfirmDialog from '@/Components/ConfirmDialog';
import EntityLink from '@/Components/EntityLink';
import StatusBadge from '@/Components/StatusBadge';
import { primary, quiet } from '@/Components/MyBusiness';
import FindRows from '@/Components/FindRows';
import { useCan } from '@/lib/can';
import { day } from '@/lib/local';

export default function Delivery({ run, moves }) {
    const { can } = useCan();
    const [ask, setAsk] = useState(null);
    const [busy, setBusy] = useState(false);
    const open = run.status === 'open';
    const change = (l, value) => Number(value) !== l.qty && value !== '' && router.patch(route('inventory.top-up.change', [run.id, l.id]), { qty: value }, { preserveScroll: true });
    const send = () => router.post(route(`inventory.top-up.${ask}`, run.id), {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setAsk(null); } });

    return (
        <ModuleLayout heading navConfig={navConfig} title={`Delivery ${run.id}`} breadcrumbs={[{ label: 'Stock', href: route('modules.show', 'inventory') }, { label: 'Top up branches', href: route('inventory.top-up.index') }, { label: `Delivery ${run.id}` }]}
            actions={<div className="flex flex-wrap gap-2"><a href={route('inventory.top-up.print', run.id)} target="_blank" rel="noreferrer" className={quiet}>Print the pick list</a>
                {open && can('inventory.top-up.leave') && moves.length > 0 && <button type="button" onClick={() => setAsk('leave')} className={primary}>It has left</button>}</div>}>
            <div className="max-w-4xl space-y-5">
                <p className="text-base text-slate-700">From <EntityLink type="branch" id={run.from.id} label={run.from.name} />{run.driver && `. ${run.driver} drives`}. Made by {run.made_by ?? 'the system'} on {day(run.made_at)}{run.left_at && `, left on ${day(run.left_at)}`}.{run.status === 'cancelled' && ' It was cancelled.'}</p>
                {open && <p className="text-base text-slate-700">Found fewer on the shelf? Change the number. 0 takes the part out.</p>}
                {moves.map((m) => (
                    <section key={m.id} className="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                        <h2 className="flex flex-wrap items-center gap-3 border-b border-slate-200 bg-slate-50 px-4 py-3 text-lg font-semibold">{m.to.name} <EntityLink type="transfer" id={m.id} label={m.number} mono className="text-base font-normal" /> {!open && <StatusBadge status={m.status} />}</h2>
                        <FindRows><ul className="divide-y divide-slate-200 text-base">{m.lines.map((l) => (
                            <li key={l.id} className="flex flex-wrap items-center gap-3 px-4 py-2"><span className="min-w-0 flex-1"><EntityLink type="part" id={l.part_id} label={l.number} mono className="font-semibold" /> {l.words}</span>
                                {open && can('inventory.top-up.change') ? <input type="number" min="0" step="1" defaultValue={l.qty} key={l.qty} aria-label={`${l.number} for ${m.to.name}`} onBlur={(e) => change(l, e.target.value)} onKeyDown={(e) => e.key === 'Enter' && e.currentTarget.blur()} className="min-h-11 w-24 rounded-lg border border-slate-300 px-2 text-right tabular-nums" /> : <span className="font-semibold tabular-nums">{l.qty}</span>}</li>
                        ))}</ul></FindRows>
                    </section>
                ))}
                {open && can('inventory.top-up.cancel') && <button type="button" onClick={() => setAsk('cancel')} className={`${quiet} text-red-700`}>Cancel this delivery</button>}
            </div>
            <ConfirmDialog open={ask === 'leave'} title="Has it left?" message={`The stock leaves ${run.from.name} now. Each branch presses Receive when it arrives.`} confirmLabel="It has left" processing={busy} onConfirm={send} onCancel={() => setAsk(null)} />
            <ConfirmDialog open={ask === 'cancel'} destructive title="Cancel this delivery?" message="Nothing leaves the shelf. You can make a new one." confirmLabel="Cancel the delivery" processing={busy} onConfirm={send} onCancel={() => setAsk(null)} />
        </ModuleLayout>
    );
}
