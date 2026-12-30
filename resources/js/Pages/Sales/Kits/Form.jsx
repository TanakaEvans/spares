import { useState } from 'react';
import { Head, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Plus, Trash2, Wand2 } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/inventory';
import EntityLink from '@/Components/EntityLink';
import FormField from '@/Components/FormField';
import MoreFields from '@/Components/MoreFields';
import UnsavedChanges from '@/Components/UnsavedChanges';
import PartPicker from '@/Components/Sales/PartPicker';
import { newRef } from '@/Components/Kits/kits';
import Select from '@/Components/Select';

const card = 'space-y-4 rounded-xl border border-slate-200 bg-white p-6';
const quiet = 'inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 font-medium text-slate-800 hover:bg-slate-100 disabled:opacity-40';
const blank = (type) => ({ key: newRef(), type, part: null, part_id: null, category_id: '', find_words: '', labour_code_id: '', description: '', qty: 1, may_swap: type === 'part', better: null, best: null });

export default function KitForm({ kit, kinds, pricings, templates, categories, labourCodes, makes, models, branches, vatRate, packed, workshop }) {
    const { data, setData, transform, post, patch, processing, errors, isDirty } = useForm({
        name: kit?.name ?? '', kind: kit?.kind ?? 'service', branch_id: kit?.branch_id ?? '', pricing: kit?.pricing ?? 'add_up', less_pct: kit?.less_pct || '', has_levels: kit?.has_levels ?? false,
        price_good: kit?.price_good ?? '', price_better: kit?.price_better ?? '', price_best: kit?.price_best ?? '', service_km: kit?.service_km ?? '', service_months: kit?.service_months ?? '',
        notes: kit?.notes ?? '', box: kit?.box ?? null,
        lines: (kit?.lines ?? []).map((l) => ({ ...blank(l.type), ...l, key: newRef(), category_id: l.category_id ?? '', labour_code_id: l.labour_code_id ?? '', description: l.description ?? '', find_words: l.find_words ?? '' })),
        fitments: (kit?.fitments ?? []).map((f) => ({ ...f, key: newRef(), model_id: f.model_id ?? '', year_from: f.year_from ?? '', year_to: f.year_to ?? '' })),
    });
    const [adding, setAdding] = useState(false);
    const setLine = (key, change) => setData('lines', data.lines.map((l) => (l.key === key ? { ...l, ...change } : l)));
    const setCar = (key, change) => setData('fitments', data.fitments.map((f) => (f.key === key ? { ...f, ...change } : f)));
    const add = (line) => setData('lines', [...data.lines, line]);
    function move(i, by) {
        const next = [...data.lines];
        [next[i], next[i + by]] = [next[i + by], next[i]];
        setData('lines', next);
    }

    function save(e) {
        e.preventDefault();
        const empty = (v) => (v === '' ? null : v);
        transform((d) => ({
            ...Object.fromEntries(Object.entries(d).map(([k, v]) => [k, empty(v)])), box: undefined, box_part_id: d.box?.id ?? null,
            lines: d.lines.map((l) => ({ type: l.type, part_id: l.part?.id ?? null, category_id: empty(l.category_id), find_words: empty(l.find_words), labour_code_id: empty(l.labour_code_id), description: empty(l.description),
                qty: l.type === 'note' ? 1 : empty(l.qty), may_swap: l.may_swap, better_id: l.better?.id ?? null, best_id: l.best?.id ?? null })),
            fitments: d.fitments.filter((f) => f.make_id).map(({ make_id, model_id, variant_id, year_from, year_to }) => ({ make_id, model_id: empty(model_id), variant_id: variant_id ?? null, year_from: empty(year_from), year_to: empty(year_to) })),
        }));
        const done = { onError: () => window.scrollTo({ top: 0, behavior: 'smooth' }) };
        kit ? patch(route('sales.kits.update', kit.id), done) : post(route('sales.kits.store'), done);
    }

    const problems = [...new Set(Object.values(errors))];
    return (
        <ModuleLayout navConfig={navConfig} title={kit ? kit.name : 'New kit'} breadcrumbs={[{ label: 'Stock', href: route('modules.show', 'inventory') }, { label: 'Service kits', href: route('sales.kits.index') }, { label: kit ? kit.name : 'New kit' }]}>
            <Head title={kit ? kit.name : 'New kit'} />
            <UnsavedChanges when={isDirty && !processing} />
            <form onSubmit={save} onKeyDown={(e) => { if (e.key === 'Enter' && e.target.tagName === 'INPUT') e.preventDefault(); }} className="max-w-4xl space-y-5">
                {problems.length > 0 && <div role="alert" className="rounded-xl border border-red-300 bg-red-50 px-5 py-3 text-red-800">{problems.map((p) => <p key={p}>{p}</p>)}</div>}

                {!kit && data.lines.length === 0 && <BuildIt templates={templates} makes={makes} models={models} onBuilt={(made) => setData((d) => ({ ...d, ...made }))} />}

                <section className={card}>
                    <div className="grid gap-4 md:grid-cols-2">
                        <FormField label="Name of the kit" htmlFor="kit-name" required error={errors.name}><input id="kit-name" maxLength={120} value={data.name} onChange={(e) => setData('name', e.target.value)} placeholder="Minor service Hilux 2.8" /></FormField>
                        <FormField label="Kind" htmlFor="kit-kind" required error={errors.kind}><Select id="kit-kind" value={data.kind} onChange={(e) => setData('kind', e.target.value)}>{Object.entries(kinds).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</Select></FormField>
                    </div>
                    <div className="space-y-2">
                        <h2>Which cars</h2>
                        {data.fitments.length === 0 && <p className="text-slate-700">Any car. Add cars, and the kit shows when somebody looks for parts for that car.</p>}
                        {data.fitments.map((f) => (
                            <div key={f.key} className="grid grid-cols-2 gap-2 sm:grid-cols-[1fr_1fr_6rem_6rem_2.75rem]">
                                <Select aria-label="Make" value={f.make_id} onChange={(e) => setCar(f.key, { make_id: e.target.value, model_id: '', variant_id: null })}><option value="">Make…</option>{makes.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</Select>
                                <Select aria-label="Model" value={f.model_id} disabled={!f.make_id} onChange={(e) => setCar(f.key, { model_id: e.target.value, variant_id: null })}><option value="">All models</option>{models.filter((m) => String(m.make_id) === String(f.make_id)).map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</Select>
                                <input aria-label="From year" type="number" placeholder="From" value={f.year_from} onChange={(e) => setCar(f.key, { year_from: e.target.value })} />
                                <input aria-label="To year" type="number" placeholder="To" value={f.year_to} onChange={(e) => setCar(f.key, { year_to: e.target.value })} />
                                <Icon label="Remove this car" onClick={() => setData('fitments', data.fitments.filter((x) => x.key !== f.key))}><Trash2 className="h-4 w-4" /></Icon>
                            </div>
                        ))}
                        <button type="button" className={quiet} onClick={() => setData('fitments', [...data.fitments, { key: newRef(), make_id: '', model_id: '', year_from: '', year_to: '' }])}><Plus className="h-4 w-4" />Add a car</button>
                    </div>
                </section>

                <section className={card}>
                    <h2>What is in it</h2>
                    <ul className="divide-y divide-slate-200">
                        {data.lines.map((l, i) => (
                            <li key={l.key} className="space-y-2 py-3">
                                <div className="flex items-start gap-3">
                                    <div className="min-w-0 flex-1 space-y-2">
                                        {l.type === 'part' && (l.part ? <p><EntityLink type="part" id={l.part.id} label={l.part.part_number} mono className="font-semibold" /> <span className="text-slate-800">{l.part.description}</span></p>
                                            : <><p className="font-medium text-amber-900">{l.wanted ? `${l.wanted}: nothing in your parts fits this car. Choose it, or remove the line.` : 'Choose the part'}</p><PartPicker vatRate={vatRate} placeholder="Find the part" onPick={(part) => setLine(l.key, { part })} /></>)}
                                        {l.type === 'choose' && (
                                            <div className="grid gap-2 sm:grid-cols-3">
                                                <input aria-label="What is chosen" placeholder="Name, such as engine oil" value={l.description} onChange={(e) => setLine(l.key, { description: e.target.value })} />
                                                <Select aria-label="Type of part" value={l.category_id} onChange={(e) => setLine(l.key, { category_id: e.target.value })}><option value="">Type of part…</option>{categories.map((c) => <option key={c.id} value={c.id}>{c.parent_id ? '  ' : ''}{c.name}</option>)}</Select>
                                                <input aria-label="Only parts with these words" placeholder="Only with words, such as 5W30" value={l.find_words} onChange={(e) => setLine(l.key, { find_words: e.target.value })} />
                                            </div>
                                        )}
                                        {l.type === 'labour' && (
                                            <div className="grid gap-2 sm:grid-cols-2">
                                                <Select aria-label="Labour" value={l.labour_code_id} onChange={(e) => { const c = labourCodes.find((x) => String(x.id) === e.target.value); setLine(l.key, { labour_code_id: e.target.value, description: c?.description ?? l.description, qty: Number(c?.standard_hours) || l.qty }); }}><option value="">Other labour</option>{labourCodes.map((c) => <option key={c.id} value={c.id}>{c.description}</option>)}</Select>
                                                <input aria-label="Name of the labour" placeholder="Name on the job card" value={l.description} onChange={(e) => setLine(l.key, { description: e.target.value })} />
                                            </div>
                                        )}
                                        {l.type === 'note' && <input aria-label="Note" placeholder="A note for the seller or mechanic" value={l.description} onChange={(e) => setLine(l.key, { description: e.target.value })} />}
                                    </div>
                                    {l.type !== 'note' && <label className="w-24 shrink-0 text-sm text-slate-700">{l.type === 'labour' ? 'Hours' : 'How many'}<input type="number" min="0.01" step="any" value={l.qty} onChange={(e) => setLine(l.key, { qty: e.target.value })} className="w-full text-right tabular-nums border border-slate-300 px-3" /></label>}
                                    <div className="flex shrink-0">
                                        <Icon label="Move up" disabled={i === 0} onClick={() => move(i, -1)}><ArrowUp className="h-4 w-4" /></Icon>
                                        <Icon label="Move down" disabled={i === data.lines.length - 1} onClick={() => move(i, 1)}><ArrowDown className="h-4 w-4" /></Icon>
                                        <Icon label="Remove" onClick={() => setData('lines', data.lines.filter((x) => x.key !== l.key))}><Trash2 className="h-4 w-4" /></Icon>
                                    </div>
                                </div>
                                {l.type === 'part' && l.part && (
                                    <div className="flex flex-wrap items-center gap-x-6 gap-y-2 text-slate-800">
                                        <label className="flex items-center gap-2"><input type="checkbox" checked={l.may_swap} onChange={(e) => setLine(l.key, { may_swap: e.target.checked })} />The seller may use another part</label>
                                        <button type="button" onClick={() => setLine(l.key, { part: null, wanted: null })} className="font-medium text-orange-800 underline underline-offset-2">Change the part</button>
                                    </div>
                                )}
                                {l.type === 'part' && l.part && data.has_levels && (
                                    <div className="grid gap-3 rounded-lg bg-slate-50 p-3 sm:grid-cols-2">
                                        {[['better', 'Better'], ['best', 'Best']].map(([level, label]) => (
                                            <div key={level}><p className="mb-1 text-sm font-medium text-slate-800">{label}: {l[level] ? <span className="font-mono">{l[level].part_number}</span> : level === 'best' && l.better ? 'the same as Better' : 'the same part'}
                                                {l[level] && <button type="button" onClick={() => setLine(l.key, { [level]: null })} className="ml-2 text-orange-800 underline">Remove</button>}</p>
                                                {!l[level] && <PartPicker vatRate={vatRate} placeholder={`Part for ${label}`} onPick={(p) => setLine(l.key, { [level]: p })} />}</div>
                                        ))}
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                    {adding && <PartPicker autoFocus vatRate={vatRate} placeholder="Find a part to add, or 5*CODE for five" onPick={(p, qty) => { add({ ...blank('part'), part: p, qty: qty ?? 1 }); }} />}
                    <div className="flex flex-wrap gap-2">
                        <button type="button" className={quiet} onClick={() => setAdding(true)}><Plus className="h-4 w-4" />Add a part</button>
                        <button type="button" className={quiet} onClick={() => add(blank('choose'))}><Plus className="h-4 w-4" />Seller chooses (oil)</button>
                        {workshop && <button type="button" className={quiet} onClick={() => add(blank('labour'))}><Plus className="h-4 w-4" />Labour</button>}
                        <button type="button" className={quiet} onClick={() => add(blank('note'))}><Plus className="h-4 w-4" />Note</button>
                    </div>
                </section>

                <section className={card}>
                    <h2>Price</h2>
                    <fieldset className="space-y-1">
                        {Object.entries(pricings).map(([k, v]) => <label key={k} className="flex min-h-10 items-center gap-3 text-slate-800"><input type="radio" name="pricing" checked={data.pricing === k} onChange={() => setData('pricing', k)} />{v}</label>)}
                    </fieldset>
                    <label className="flex items-center gap-3 text-slate-800"><input type="checkbox" checked={data.has_levels} onChange={(e) => setData('has_levels', e.target.checked)} />Offer it in three levels: Good, Better and Best</label>
                    {data.pricing === 'less_pct' && <div className="w-40"><FormField label="Percent off" htmlFor="kit-less" required error={errors.less_pct}><input id="kit-less" type="number" min="0" max="90" step="any" value={data.less_pct} onChange={(e) => setData('less_pct', e.target.value)} /></FormField></div>}
                    {data.pricing === 'one_price' && (
                        <div className="grid gap-4 sm:grid-cols-3">
                            {[['price_good', data.has_levels ? 'Good' : 'Price of the kit'], ...(data.has_levels ? [['price_better', 'Better'], ['price_best', 'Best']] : [])].map(([k, label]) => (
                                <FormField key={k} label={`${label}${vatRate > 0 ? ' (with VAT)' : ''}`} htmlFor={k} required={k === 'price_good'} error={errors[k]}><input id={k} type="number" min="0" step="0.01" value={data[k]} onChange={(e) => setData(k, e.target.value)} /></FormField>
                            ))}
                        </div>
                    )}
                    {workshop && <p className="text-sm text-slate-700">The price is for the parts. Labour is charged on top, on the job card.</p>}
                </section>

                <MoreFields hint={packed ? 'Next service, branch, box, notes' : 'Next service, branch, notes'} errors={errors} fields={['service_km', 'service_months', 'branch_id', 'box_part_id', 'notes']}>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <FormField label="Due again after (km)" htmlFor="kit-km" error={errors.service_km}><input id="kit-km" type="number" min="1" value={data.service_km} onChange={(e) => setData('service_km', e.target.value)} /></FormField>
                        <FormField label="Or after (months)" htmlFor="kit-months" error={errors.service_months}><input id="kit-months" type="number" min="1" value={data.service_months} onChange={(e) => setData('service_months', e.target.value)} /></FormField>
                        {branches.length > 1 && <FormField label="Sold at" htmlFor="kit-branch" error={errors.branch_id}><Select id="kit-branch" value={data.branch_id} onChange={(e) => setData('branch_id', e.target.value)}><option value="">Every branch</option>{branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</Select></FormField>}
                    </div>
                    {packed && <FormField label="Part number of the packed box" error={errors.box_part_id} help="Make a part for the box first. Then pack boxes under Stock › Pack kits.">
                        {data.box ? <p><span className="font-mono font-semibold">{data.box.part_number}</span> {data.box.description} <button type="button" onClick={() => setData('box', null)} className="ml-2 text-orange-800 underline">Remove</button></p> : <PartPicker vatRate={vatRate} onPick={(p) => setData('box', p)} />}
                    </FormField>}
                    <FormField label="Notes" htmlFor="kit-notes" error={errors.notes}><textarea id="kit-notes" rows={3} value={data.notes} onChange={(e) => setData('notes', e.target.value)} /></FormField>
                </MoreFields>

                <div className="flex justify-end gap-3">
                    <button type="button" onClick={() => window.history.back()} className={quiet}>Cancel</button>
                    <button type="submit" disabled={processing || data.lines.length === 0} title={data.lines.length === 0 ? 'Add a part first' : undefined} className="rounded-lg bg-orange-700 px-6 py-2.5 font-medium text-white hover:bg-orange-800 disabled:opacity-40">{processing ? 'Saving…' : 'Save kit'}</button>
                </div>
            </form>
        </ModuleLayout>
    );
}

const Icon = ({ label, children, ...rest }) => <button type="button" aria-label={label} title={label} className="flex h-11 w-10 items-center justify-center rounded-lg text-slate-700 hover:bg-slate-100 disabled:opacity-30" {...rest}>{children}</button>;

/** *Build it for me*: choose the work and the car; the parts known to fit are filled in. */
function BuildIt({ templates, makes, models, onBuilt }) {
    const [ask, setAsk] = useState({ template: Object.keys(templates)[0], make_id: '', model_id: '', year: '' });
    const [state, setState] = useState(null);
    const set = (k) => (e) => setAsk((a) => ({ ...a, [k]: e.target.value, ...(k === 'make_id' ? { model_id: '' } : {}) }));

    async function build() {
        setState('busy');
        try {
            const { data } = await window.axios.post(route('sales.kits.suggest'), { ...ask, model_id: ask.model_id || null, year: ask.year || null });
            const t = templates[ask.template];
            const make = makes.find((m) => String(m.id) === ask.make_id); const model = models.find((m) => String(m.id) === ask.model_id);
            onBuilt({
                name: [t.label, make?.name, model?.name, ask.year].filter(Boolean).join(' '), kind: t.kind, service_km: t.km ?? '', service_months: t.months ?? '',
                fitments: [{ key: newRef(), make_id: ask.make_id, model_id: ask.model_id, year_from: ask.year, year_to: ask.year }],
                lines: data.lines.map((l) => ({ ...blank(l.type), ...l, key: newRef(), part: l.part_id ? { id: l.part_id, part_number: l.part_number, description: l.description } : null, category_id: l.category_id ?? '', labour_code_id: l.labour_code_id ?? '', description: l.type === 'part' ? '' : l.description })),
            });
        } catch { setState('Could not build it. Try again.'); }
    }

    return (
        <section className="space-y-4 rounded-xl border border-sky-300 bg-sky-50 p-6">
            <h2 className="flex items-center gap-2"><Wand2 className="h-5 w-5 text-sky-700" />Build it for me</h2>
            <p className="text-slate-800">Choose the work and the car. The parts that fit are filled in. Check every line before you save.</p>
            <div className="grid gap-3 sm:grid-cols-4">
                <Select aria-label="Work" value={ask.template} onChange={set('template')}>{Object.entries(templates).map(([k, t]) => <option key={k} value={k}>{t.label}</option>)}</Select>
                <Select aria-label="Make" value={ask.make_id} onChange={set('make_id')}><option value="">Make…</option>{makes.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</Select>
                <Select aria-label="Model" value={ask.model_id} onChange={set('model_id')} disabled={!ask.make_id}><option value="">All models</option>{models.filter((m) => String(m.make_id) === ask.make_id).map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</Select>
                <input aria-label="Year" type="number" placeholder="Year" value={ask.year} onChange={set('year')} />
            </div>
            {state && state !== 'busy' && <p role="alert" className="text-red-700">{state}</p>}
            <button type="button" className={quiet} disabled={!ask.make_id || state === 'busy'} onClick={build}>{state === 'busy' ? 'Looking…' : 'Fill in the parts'}</button>
        </section>
    );
}
