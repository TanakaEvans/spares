import { useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Check, Pencil, X } from 'lucide-react';
import { Card, Field, input, quiet } from '@/Components/MoneyPages';
import Select from '@/Components/Select';

const KIND = { cash: 'Cash', card: 'Card', eft: 'Phone or bank' };
const DEFAULTS = [['cash', 'Cash'], ['card', 'Card'], ['eft', 'EFT / phone'], ['account', 'On account']];

/** Ways to pay beside cash, card and EFT in the shop's own currency. */
export default function WaysToPay({ ways, currencies, defaultPaymentMethod = 'cash' }) {
    const { errors } = usePage().props;
    const [adding, setAdding] = useState(false);
    const [busy, setBusy] = useState(null);
    const [renaming, setRenaming] = useState(null); // PayWay id
    const [draft, setDraft] = useState('');
    const form = useForm({ name: '', method: 'eft', currency: currencies.find((c) => c.is_base)?.code ?? '', needs_reference: true });
    const set = (code, on) => router.patch(route('admin.currencies.ways.toggle'), { code, on }, { preserveScroll: true, onStart: () => setBusy(code), onFinish: () => setBusy(null) });
    const activeSaved = ways.filter((w) => w.id && w.on);
    const atTop = (w) => activeSaved[0]?.id === w.id;
    const atBottom = (w) => activeSaved[activeSaved.length - 1]?.id === w.id;
    const rename = (w) => { setRenaming(w.id); setDraft(w.name); };
    const commit = (w) => {
        if (draft.trim() === '' || draft.trim() === w.name) { setRenaming(null); return; }
        router.patch(route('admin.currencies.ways.rename', w.id), { name: draft.trim() }, { preserveScroll: true, onFinish: () => setRenaming(null) });
    };
    const move = (w, direction) => router.patch(route('admin.currencies.ways.move', w.id), { direction }, { preserveScroll: true });
    const setDefault = (method) => router.patch(route('admin.currencies.ways.default'), { method }, { preserveScroll: true });
    return (
        <Card title="Ways to pay">
            <p className="mb-2 text-base text-slate-700">Cash, card and EFT in your own currency are always there. Switch on what else your customers pay with.</p>
            <div className="mb-4 flex items-center gap-3">
                <label htmlFor="default-way" className="text-base font-medium text-slate-800">The till opens on</label>
                <Select id="default-way" value={defaultPaymentMethod} onChange={(e) => setDefault(e.target.value)} className={input} style={{ maxWidth: '12rem' }}>
                    {DEFAULTS.map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                </Select>
            </div>
            {errors.way && <p role="alert" className="mb-2 text-base text-red-700">{errors.way}</p>}
            {errors.name && <p role="alert" className="mb-2 text-base text-red-700">{errors.name}</p>}
            <ul className="divide-y divide-slate-200">
                {ways.map((w) => (
                    <li key={w.code} className="flex min-h-14 items-center gap-3 py-2 text-base">
                        <span className="min-w-0 flex-1 font-medium text-slate-900">
                            {renaming === w.id ? (
                                <span className="flex items-center gap-2">
                                    <input autoFocus value={draft} maxLength={40} onChange={(e) => setDraft(e.target.value)}
                                        onKeyDown={(e) => { if (e.key === 'Enter') commit(w); if (e.key === 'Escape') setRenaming(null); }}
                                        className={`${input} max-w-xs`} aria-label={`Rename ${w.name}`} />
                                    <button type="button" onClick={() => commit(w)} className="p-1 text-emerald-700 hover:text-emerald-900" aria-label="Save"><Check className="h-5 w-5" /></button>
                                    <button type="button" onClick={() => setRenaming(null)} className="p-1 text-slate-500 hover:text-slate-800" aria-label="Cancel"><X className="h-5 w-5" /></button>
                                </span>
                            ) : (
                                <>
                                    {w.name}
                                    {w.id && (
                                        <button type="button" onClick={() => rename(w)} className="ml-2 text-slate-500 hover:text-orange-700" aria-label={`Rename ${w.name}`} title="Rename"><Pencil className="inline h-4 w-4" /></button>
                                    )}
                                    <span className="block text-sm font-normal text-slate-600">{KIND[w.method]}, {w.currency}{w.needs_reference && ', asks for the reference number'}</span>
                                </>
                            )}
                        </span>
                        {w.id && w.on && activeSaved.length > 1 && (
                            <span className="flex items-center gap-1">
                                <button type="button" disabled={atTop(w)} onClick={() => move(w, 'up')} className="p-1 text-slate-500 enabled:hover:text-orange-700 disabled:opacity-30" aria-label={`Move ${w.name} up`} title="Move up"><ArrowUp className="h-4 w-4" /></button>
                                <button type="button" disabled={atBottom(w)} onClick={() => move(w, 'down')} className="p-1 text-slate-500 enabled:hover:text-orange-700 disabled:opacity-30" aria-label={`Move ${w.name} down`} title="Move down"><ArrowDown className="h-4 w-4" /></button>
                            </span>
                        )}
                        <button type="button" role="switch" aria-checked={w.on} aria-label={w.name} disabled={busy === w.code} onClick={() => set(w.code, !w.on)}
                            className={`relative h-7 w-12 shrink-0 rounded-full transition disabled:opacity-50 ${w.on ? 'bg-emerald-600' : 'bg-slate-400'}`}><span className={`absolute top-1 h-5 w-5 rounded-full bg-white transition-all ${w.on ? 'left-6' : 'left-1'}`} /></button>
                    </li>
                ))}
            </ul>
            {!adding ? <button type="button" onClick={() => setAdding(true)} className={`${quiet} mt-3`}>Add another way</button> : (
                <form onSubmit={(e) => { e.preventDefault(); form.post(route('admin.currencies.ways.store'), { preserveScroll: true, onSuccess: () => { form.reset(); setAdding(false); } }); }} className="mt-4 space-y-4 border-t border-slate-200 pt-4">
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field label="Name on the till" error={form.errors.name}><input value={form.data.name} maxLength={40} onChange={(e) => form.setData('name', e.target.value)} className={input} /></Field>
                        <Field label="What is it?" error={form.errors.method}><Select value={form.data.method} onChange={(e) => form.setData('method', e.target.value)} className={input}>{Object.entries(KIND).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select></Field>
                        <Field label="Currency" error={form.errors.currency}><Select value={form.data.currency} onChange={(e) => form.setData('currency', e.target.value)} className={input}>{currencies.map((c) => <option key={c.code} value={c.code}>{c.name}</option>)}</Select></Field>
                    </div>
                    <label className="flex min-h-11 items-center gap-3 text-base text-slate-800"><input type="checkbox" checked={form.data.needs_reference} onChange={(e) => form.setData('needs_reference', e.target.checked)} />The cashier must type the reference number</label>
                    <div className="flex gap-3"><button type="submit" disabled={form.processing || !form.data.name.trim()} className={quiet}>Add it</button><button type="button" onClick={() => setAdding(false)} className="min-h-11 px-3 text-base text-slate-700">Cancel</button></div>
                </form>
            )}
        </Card>
    );
}
