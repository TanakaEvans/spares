import { useEffect, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Pencil, Plus, Trash2 } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/sales';
import CustomerSearch from '@/Components/CustomerSearch';
import MoreFields from '@/Components/MoreFields';
import RecordDialog from '@/Components/RecordDialog';
import PartPicker from '@/Components/Sales/PartPicker';
import { Card, Field, day, input, primary } from '@/Components/MoneyPages';
import { money } from '@/Components/Pos/posMath';
import Select from '@/Components/Select';
import { today } from '@/lib/local';
import { useDeleteRecord, useRecordEditor } from '@/lib/records';

const BLANK = { category_id: '', brand_id: '', customer_group_id: '', branch_id: '', cost_from: '', cost_to: '', markup_pct: '', min_markup_pct: '', rounding: 'none', starts_on: '', ends_on: '', is_active: true };
const small = 'inline-flex h-11 w-11 items-center justify-center rounded-lg text-slate-700 hover:bg-slate-100 disabled:opacity-30';

export default function PriceRules({ rules, usual, typedPrices, categories, brands, groups, branches, roundings, vatRate }) {
    const editor = useRecordEditor(BLANK);
    const { confirmDelete, deleteDialog } = useDeleteRecord();
    const { data, setData, errors } = editor.form;
    const set = (k) => (e) => setData(k, e.target.value);
    const edit = (r) => editor.open(r, Object.fromEntries(Object.keys(BLANK).map((k) => [k, r[k] ?? ''])));
    const move = (r, to) => router.post(route('sales.price-rules.move', r.id), { to }, { preserveScroll: true });
    const notes = (r) => [r.min_markup_pct !== null && `never below cost plus ${r.min_markup_pct}%`, r.rounding !== 'none' && roundings.find((x) => x.key === r.rounding)?.label.toLowerCase(), r.starts_on && `from ${day(r.starts_on)}`, r.ends_on && `until ${day(r.ends_on)}`].filter(Boolean).join(', ');

    return (
        <ModuleLayout navConfig={navConfig} title="Price rules" breadcrumbs={[{ label: 'Sell', href: route('modules.show', 'sales') }, { label: 'Price rules' }]}
            actions={<button type="button" onClick={() => editor.open()} className={primary}><Plus className="h-4 w-4" />New rule</button>}>
            <Head title="Price rules" />
            <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_24rem]">
                <div className="min-w-0 space-y-4">
                    <p className="text-base text-slate-700">
                        A part without a typed price gets its price here, from what it cost you. The first rule that fits decides.
                        {typedPrices > 0 && <> {typedPrices} parts have a typed price: see <Link href={route('sales.price-lists.index')} className="font-medium text-orange-800 underline underline-offset-2">Price lists</Link>.</>}
                    </p>
                    <ol className="space-y-2">
                        {rules.map((r, i) => (
                            <li key={r.id} className={`flex flex-wrap items-center gap-x-4 gap-y-2 rounded-xl border border-slate-200 bg-white p-4 ${r.is_active ? '' : 'bg-slate-50'}`}>
                                <span className="w-6 text-lg font-semibold tabular-nums text-slate-700">{i + 1}</span>
                                <div className="min-w-0 flex-1 basis-60">
                                    <p className="text-base font-semibold text-slate-900">{r.says}</p>
                                    {notes(r) && <p className="text-base text-slate-700">{notes(r)[0].toUpperCase() + notes(r).slice(1)}</p>}
                                    <p className="text-sm text-slate-600">
                                        {!r.is_active ? 'Switched off' : r.ends_on && r.ends_on < today() ? 'Over' : r.starts_on && r.starts_on > today() ? 'Not started yet' : r.cost_from !== null || r.cost_to !== null ? `Up to ${r.parts} parts, depending on what they cost` : `${r.parts} ${r.parts === 1 ? 'part' : 'parts'}`}
                                    </p>
                                    {r.covered_by && <p className="text-sm font-medium text-amber-800">Never used: rule {r.covered_by} already takes all of these. Move this one above it.</p>}
                                </div>
                                <div className="flex">
                                    <button type="button" className={small} aria-label={`Move rule ${i + 1} up`} disabled={i === 0} onClick={() => move(r, 'up')}><ArrowUp className="h-5 w-5" /></button>
                                    <button type="button" className={small} aria-label={`Move rule ${i + 1} down`} disabled={i === rules.length - 1} onClick={() => move(r, 'down')}><ArrowDown className="h-5 w-5" /></button>
                                    <button type="button" className={small} aria-label={`Change rule ${i + 1}`} onClick={() => edit(r)}><Pencil className="h-5 w-5" /></button>
                                    <button type="button" className={small} aria-label={`Delete rule ${i + 1}`} onClick={() => confirmDelete({ url: route('sales.price-rules.destroy', r.id), label: `rule ${i + 1}`, message: 'Parts it priced get their price from the next rule that fits.' })}><Trash2 className="h-5 w-5" /></button>
                                </div>
                            </li>
                        ))}
                        <li className="flex items-center gap-4 rounded-xl border border-dashed border-slate-300 p-4">
                            <span className="w-6" />
                            <p className="text-base text-slate-800">{usual.on ? <><b className="font-semibold">Everything else:</b> cost plus {usual.pct}%</> : <><b className="font-semibold">Everything else</b> has no price until you type one</>}</p>
                        </li>
                    </ol>
                </div>
                <TryIt rules={rules} vatRate={vatRate} />
            </div>

            <RecordDialog open={editor.isOpen} onClose={editor.close} title={editor.isEdit ? 'Change the rule' : 'New price rule'} processing={editor.form.processing} dirty={editor.form.isDirty}
                description="Leave a box empty when it does not matter." onSubmit={() => editor.submit(route('sales.price-rules.store'), (r) => route('sales.price-rules.update', r.id))}>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Part type" error={errors.category_id}><Select value={data.category_id} onChange={set('category_id')} className={input}><option value="">All part types</option>{categories.map((c) => <option key={c.id} value={c.id}>{'\u00a0\u00a0\u00a0'.repeat(c.depth)}{c.name}</option>)}</Select></Field>
                    <Field label="Brand" error={errors.brand_id}><Select value={data.brand_id} onChange={set('brand_id')} className={input}><option value="">All brands</option>{brands.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</Select></Field>
                    <Field label="Costs us from" error={errors.cost_from}><input type="number" min="0" step="0.01" value={data.cost_from} onChange={set('cost_from')} className={input} /></Field>
                    <Field label="Up to" hint="A part of exactly this cost belongs to the next rule." error={errors.cost_to}><input type="number" min="0" step="0.01" value={data.cost_to} onChange={set('cost_to')} className={input} /></Field>
                    <Field label="Cost plus (%)" error={errors.markup_pct}><input type="number" min="0" max="1000" step="0.5" required value={data.markup_pct} onChange={set('markup_pct')} className={input} /></Field>
                    <Field label="Never below cost plus (%)" hint="Lower needs approval at the till." error={errors.min_markup_pct}><input type="number" min="0" step="0.5" value={data.min_markup_pct} onChange={set('min_markup_pct')} className={input} /></Field>
                    <Field label="Round the price" hint="Always up." error={errors.rounding}><Select value={data.rounding} onChange={set('rounding')} className={input}>{roundings.map((r) => <option key={r.key} value={r.key}>{r.label}</option>)}</Select></Field>
                </div>
                <MoreFields label="Only for some customers, a branch or some days" open={!!(data.customer_group_id || data.branch_id || data.starts_on || data.ends_on || !data.is_active)} errors={errors} fields={['customer_group_id', 'branch_id', 'starts_on', 'ends_on']}>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Customer group" error={errors.customer_group_id}><Select value={data.customer_group_id} onChange={set('customer_group_id')} className={input}><option value="">All customers</option>{groups.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}</Select></Field>
                        {branches.length > 1 && <Field label="Branch" error={errors.branch_id}><Select value={data.branch_id} onChange={set('branch_id')} className={input}><option value="">All branches</option>{branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</Select></Field>}
                        <Field label="First day" error={errors.starts_on}><input type="date" value={data.starts_on} onChange={set('starts_on')} className={input} /></Field>
                        <Field label="Last day" error={errors.ends_on}><input type="date" value={data.ends_on} onChange={set('ends_on')} className={input} /></Field>
                    </div>
                    <label className="mt-4 flex items-center gap-3 text-base text-slate-900"><input type="checkbox" checked={!!data.is_active} onChange={(e) => setData('is_active', e.target.checked)} className="h-5 w-5 rounded border-slate-400 text-orange-700" />Use this rule</label>
                </MoreFields>
            </RecordDialog>
            {deleteDialog}
        </ModuleLayout>
    );
}

function TryIt({ rules, vatRate }) {
    const [part, setPart] = useState(null);
    const [customer, setCustomer] = useState(null);
    const [answer, setAnswer] = useState(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        if (!part) { setAnswer(null); return undefined; }
        let mine = true; // a slow answer must not replace a newer one
        setFailed(false);
        window.axios.get(route('sales.price-rules.try'), { params: { part_id: part.id, customer_id: customer?.id } }).then((r) => mine && setAnswer(r.data)).catch(() => mine && (setAnswer(null), setFailed(true)));
        return () => { mine = false; };
    }, [part, customer, rules]);

    return (
        <Card title="Try it">
            <div className="space-y-4">
                <Field label="Which part?"><PartPicker vatRate={vatRate} onPick={setPart} placeholder="Part number or name" /></Field>
                <div><p className="mb-1 text-base font-medium text-slate-800">For which customer? <span className="font-normal text-slate-600">(if it matters)</span></p><CustomerSearch value={customer} onChange={setCustomer} lookupRoute="sales.pos.customer-lookup" /></div>
                {failed && <p role="alert" className="text-base text-red-700">That did not work. Choose the part again.</p>}
                {answer && (
                    <div aria-live="polite" className="border-t border-slate-200 pt-4">
                        <p className="text-base text-slate-800"><b className="font-semibold">{answer.part}</b> {answer.description}</p>
                        <p className="mt-1 text-3xl font-semibold tabular-nums text-slate-900">{answer.price === null ? 'No price' : money(answer.price)}</p>
                        <p className="mt-2 text-base text-slate-800">{answer.why}</p>
                        {answer.cost > 0 && <p className="mt-2 text-base text-slate-700">It cost you {money(answer.cost)}{vatRate > 0 && ' before VAT'}.{answer.lowest !== null && ` Below ${money(answer.lowest)} somebody must approve it.`}</p>}
                    </div>
                )}
            </div>
        </Card>
    );
}
