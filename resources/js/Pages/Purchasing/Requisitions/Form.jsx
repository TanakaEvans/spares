import { useState } from 'react';
import { Head, useForm } from '@inertiajs/react';
import { Send, Trash2 } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/purchasing';
import EntityLink from '@/Components/EntityLink';
import FormField from '@/Components/FormField';
import PartLinePicker from '@/Components/PartLinePicker';
import Select from '@/Components/Select';
import UnsavedChanges from '@/Components/UnsavedChanges';
import { today } from '@/lib/local';

const input = 'w-full rounded-lg border border-slate-300 px-3 text-base';
const send = (rows) => rows.map(({ part_id, qty }) => ({ part_id, qty }));

/** Ask for parts to be bought: what, how many, and why. No supplier and no price: the buyer knows those. */
export default function RequisitionForm({ requisition, lines: start, branches, branch }) {
    const [lines, setLines] = useState(start);
    const form = useForm({ branch_id: branch, needed_by: requisition?.needed_by ?? '', urgent: requisition?.urgent ?? false, purpose: requisition?.purpose ?? '', lines: send(start) });
    const { data, setData, errors, processing } = form;
    const sync = (next) => { setLines(next); setData('lines', send(next)); };
    const add = (part, qty = 1) => (lines.some((l) => l.part_id === part.id)
        ? sync(lines.map((l) => (l.part_id === part.id ? { ...l, qty: Number(l.qty) + qty } : l)))
        : sync([...lines, { ...part, part_id: part.id, qty }]));
    const lineError = Object.entries(errors).find(([k]) => k.startsWith('lines'))?.[1];

    function save(andSend) {
        form.transform((d) => ({ ...d, send: andSend }));
        requisition ? form.put(route('purchasing.requisitions.update', requisition.id)) : form.post(route('purchasing.requisitions.store'));
    }

    const title = requisition ? `Change ${requisition.number}` : 'New requisition';
    return (
        <ModuleLayout navConfig={navConfig} title={title} breadcrumbs={[{ label: 'Buy', href: route('modules.show', 'purchasing') }, { label: 'Purchase Requisitions', href: route('purchasing.requisitions.index') }, { label: title }]}>
            <Head title={title} />
            <UnsavedChanges when={form.isDirty && !processing} />
            <form onSubmit={(e) => { e.preventDefault(); save(true); }} className="max-w-4xl space-y-5">
                {requisition?.status === 'declined' && <p className="rounded-xl border border-red-200 bg-red-50 p-4 text-base text-red-800"><strong>Not approved.</strong> {requisition.answer}</p>}

                <section className="rounded-xl border border-slate-200 bg-white p-6">
                    <h2 className="mb-3">Which parts do you need?</h2>
                    <PartLinePicker branchId={data.branch_id} lookupRoute="purchasing.requisitions.part-lookup" placeholder="Part number or name. Type 3*NUMBER for three" onPick={add} />
                    {lineError && <p role="alert" className="mt-2 text-base text-red-700">{lineError}</p>}
                    {lines.length === 0 ? <p className="mt-4 text-base text-slate-600">Nothing chosen yet. Find a part above and press Enter.</p> : (
                        <ul className="mt-4 divide-y divide-slate-200">
                            {lines.map((l) => (
                                <li key={l.part_id} className="flex flex-wrap items-center gap-4 py-3">
                                    <span className="min-w-0 flex-1 basis-60"><EntityLink type="part" id={l.part_id} label={l.part_number} mono className="font-semibold" /> {l.description}
                                        <span className="block text-sm text-slate-700">{l.on_hand} on the shelf</span>
                                        {(l.coming > 0 || l.asked > 0) && (
                                            <span role="status" className="block text-sm font-medium text-amber-900">
                                                {[l.coming > 0 && `${l.coming} already on order`, l.asked > 0 && `${l.asked} already asked for by somebody`].filter(Boolean).join(', ')}. Do you need more?
                                            </span>
                                        )}</span>
                                    <label className="flex items-center gap-2 text-base text-slate-800">How many
                                        <input type="number" min="0.01" step="any" value={l.qty} aria-label={`How many of ${l.part_number}`} onChange={(e) => sync(lines.map((x) => (x.part_id === l.part_id ? { ...x, qty: e.target.value } : x)))} className="w-28 rounded-lg border border-slate-300 px-3 text-right text-base tabular-nums" /></label>
                                    <button type="button" onClick={() => sync(lines.filter((x) => x.part_id !== l.part_id))} aria-label={`Take ${l.part_number} off`} className="rounded-lg p-2 text-slate-600 hover:bg-red-50 hover:text-red-700"><Trash2 className="h-5 w-5" /></button>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="grid gap-4 rounded-xl border border-slate-200 bg-white p-6 md:grid-cols-2">
                    <FormField label="What is it for?" htmlFor="pr-purpose" error={errors.purpose} className="md:col-span-2">
                        <input id="pr-purpose" maxLength={300} value={data.purpose} onChange={(e) => setData('purpose', e.target.value)} className={input} />
                    </FormField>
                    <FormField label="Needed by (may stay empty)" htmlFor="pr-needed" error={errors.needed_by}>
                        <input id="pr-needed" type="date" min={today()} value={data.needed_by} onChange={(e) => setData('needed_by', e.target.value)} className={input} />
                    </FormField>
                    {branches.length > 1 && (
                        <FormField label="Branch" htmlFor="pr-branch" error={errors.branch_id}>
                            <Select id="pr-branch" value={data.branch_id} onChange={(e) => setData('branch_id', Number(e.target.value))} className={input}>
                                {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                            </Select>
                        </FormField>
                    )}
                    <label className="flex min-h-11 items-center gap-3 text-base text-slate-800"><input type="checkbox" checked={data.urgent} onChange={(e) => setData('urgent', e.target.checked)} className="h-5 w-5 accent-orange-700" /> Urgent</label>
                </section>

                <div className="flex flex-wrap justify-end gap-3">
                    <button type="button" disabled={processing || lines.length === 0} onClick={() => save(false)} className="min-h-11 rounded-lg border border-slate-300 bg-white px-4 text-base font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-40">Save for later</button>
                    <button type="submit" disabled={processing || lines.length === 0} title={lines.length === 0 ? 'Add at least one part' : undefined} className="inline-flex min-h-11 items-center gap-2 rounded-lg bg-orange-700 px-5 text-base font-semibold text-white hover:bg-orange-800 disabled:opacity-40"><Send className="h-5 w-5" /> Send</button>
                </div>
            </form>
        </ModuleLayout>
    );
}
