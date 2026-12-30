import { useState } from 'react';
import { router } from '@inertiajs/react';
import ConfirmDialog from '@/Components/ConfirmDialog';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { Card, day } from '@/Components/MoneyPages';
import { useCan } from '@/lib/can';

/** The latest movements on a cash page, with a way to undo a mistake. */
export default function CashMoves({ moves }) {
    const { can } = useCan();
    const [undo, setUndo] = useState(null);
    const [busy, setBusy] = useState(false);
    return (
        <Card title="Lately">
            {moves.length === 0 ? <p className="text-base text-slate-600">Nothing yet.</p> : (
                <ul className="divide-y divide-slate-200">
                    {moves.map((m) => (
                        <li key={m.id} className={`flex flex-wrap items-center gap-x-4 gap-y-1 py-3 text-base ${m.cancelled ? 'text-slate-500' : 'text-slate-800'}`}>
                            <span className="min-w-0 flex-1 basis-60"><span className={m.cancelled ? 'line-through' : 'font-medium'}>{m.what}</span>{m.cancelled && ' (cancelled)'}
                                <span className="block text-sm text-slate-600">{day(m.when)}, {m.by}{m.reference && `, slip ${m.reference}`}{m.note && `. ${m.note}`}{m.counted === null && m.from && `. ${m.from} to ${m.to}`}</span></span>
                            <span className="text-right">{m.counted !== null
                                ? <>counted <MoneyDisplay amount={m.counted} currency={m.symbol ?? undefined} /><span className="block text-sm text-slate-600">{m.counted === m.expected ? 'exactly right' : <><MoneyDisplay amount={Math.abs(m.counted - m.expected)} currency={m.symbol ?? undefined} /> {m.counted > m.expected ? 'too much' : 'short'}</>}</span></>
                                : <MoneyDisplay amount={m.amount} currency={m.symbol ?? undefined} className="font-semibold" />}</span>
                            {!m.cancelled && can('finance.cash-movements.cancel') && <button type="button" onClick={() => setUndo(m)} className="min-h-11 px-2 text-base font-medium text-orange-800 underline">Cancel</button>}
                        </li>
                    ))}
                </ul>
            )}
            <ConfirmDialog open={undo !== null} title="Cancel this entry?" message={undo && `${undo.what}. The books go back to how they were before it.`} confirmLabel="Cancel the entry" cancelLabel="Keep it" destructive processing={busy}
                onCancel={() => setUndo(null)} onConfirm={() => router.post(route('finance.cash-movements.cancel', undo.id), {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setUndo(null); } })} />
        </Card>
    );
}
