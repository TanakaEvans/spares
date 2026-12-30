import { useState } from 'react';
import { Head, useForm } from '@inertiajs/react';
import { Minus, Plus, Trash2, TriangleAlert } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/purchasing';
import FormField from '@/Components/FormField';
import PartLinePicker from '@/Components/PartLinePicker';
import EntityLink from '@/Components/EntityLink';
import Select from '@/Components/Select';

const CONDITION_FOR = { damaged: 'damaged', incorrect_part: 'new', excess_stock: 'new', warranty: 'used' };

export default function ReturnCreate({ suppliers, branches }) {
    const { data, setData, post, processing, errors } = useForm({
        supplier_id: '', branch_id: branches[0]?.id ?? '', reason: 'damaged', notes: '', lines: [],
    });
    const [lines, setLines] = useState([]);

    const input = 'w-full rounded-lg border border-slate-300 px-3 py-2 text-sm';

    function sync(next) {
        setLines(next);
        setData('lines', next.map(({ part_id, qty, condition }) => ({ part_id, qty, condition })));
    }

    function addLine(part, qty = 1) {
        if (lines.some((l) => l.part_id === part.id)) {
            sync(lines.map((l) => (l.part_id === part.id ? { ...l, qty: l.qty + qty } : l)));
            return;
        }
        sync([...lines, {
            part_id: part.id, part_number: part.part_number, description: part.description,
            on_hand: part.on_hand, qty, condition: CONDITION_FOR[data.reason] ?? 'new',
        }]);
    }

    const overStock = lines.some((l) => l.on_hand != null && l.qty > l.on_hand);

    return (
        <ModuleLayout
            navConfig={navConfig}
            title="New Supplier Return"
            breadcrumbs={[
                { label: 'Purchasing', href: route('modules.show', 'purchasing') },
                { label: 'Returns', href: route('purchasing.returns.index') },
                { label: 'New Return' },
            ]}
        >
            <Head title="New Supplier Return" />

            <form
                onSubmit={(e) => { e.preventDefault(); post(route('purchasing.returns.store')); }}
                className="max-w-3xl space-y-6"
            >
                <div className="bg-white rounded-xl shadow-sm border border-slate-100 p-6">
                    <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <FormField label="Supplier" htmlFor="rt-supplier" required error={errors.supplier_id}>
                            <Select id="rt-supplier" value={data.supplier_id} onChange={(e) => setData('supplier_id', e.target.value)} className={input}>
                                <option value="">Select…</option>
                                {suppliers.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                            </Select>
                        </FormField>
                        <FormField label="From branch" htmlFor="rt-branch" required error={errors.branch_id}>
                            <Select id="rt-branch" value={data.branch_id} onChange={(e) => setData('branch_id', e.target.value)} className={input}>
                                {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                            </Select>
                        </FormField>
                        <FormField label="Reason" htmlFor="rt-reason" required error={errors.reason}>
                            <Select id="rt-reason" value={data.reason} onChange={(e) => setData('reason', e.target.value)} className={input}>
                                <option value="damaged">Damaged</option>
                                <option value="incorrect_part">Incorrect part</option>
                                <option value="excess_stock">Excess stock</option>
                                <option value="warranty">Warranty</option>
                            </Select>
                        </FormField>
                    </div>
                </div>

                <div className="bg-white rounded-xl shadow-sm border border-slate-100 p-6 space-y-4">
                    <h2 className="text-base font-semibold text-slate-900">Parts to return</h2>
                    <PartLinePicker
                        branchId={data.branch_id || null}
                        onPick={addLine}
                        placeholder="Search part — on-hand shown, 3*CODE for qty…"
                    />
                    {errors.lines && <p className="text-xs text-red-600">{errors.lines}</p>}

                    {overStock && (
                        <p role="alert" className="flex items-center gap-2 rounded-lg bg-amber-50 border border-amber-200 px-3 py-2 text-xs text-amber-800">
                            <TriangleAlert className="w-4 h-4 shrink-0" />
                            A line returns more than this branch holds — check the quantity.
                        </p>
                    )}

                    {lines.map((l, i) => (
                        <div key={l.part_id} className="flex items-center gap-3 text-sm">
                            <EntityLink type="part" id={l.part_id} label={l.part_number} mono className="font-semibold w-36 truncate" />
                            <span className="flex-1 min-w-0 text-slate-500 truncate">
                                {l.description}
                                {l.on_hand != null && (
                                    <span className={`ml-2 text-xs tabular-nums ${l.qty > l.on_hand ? 'font-semibold text-red-600' : 'text-slate-600'}`}>
                                        {l.on_hand} on hand
                                    </span>
                                )}
                            </span>
                            <div className="flex items-center gap-1">
                                <button type="button" onClick={() => sync(lines.map((x, idx) => idx === i ? { ...x, qty: Math.max(0, x.qty - 1) } : x))} aria-label="Decrease" className="p-1 rounded border border-slate-200 text-slate-600 hover:bg-slate-50">
                                    <Minus className="w-3.5 h-3.5" />
                                </button>
                                <input
                                    type="number" step="0.01" min="0.01" value={l.qty}
                                    aria-label={`Quantity for ${l.part_number}`}
                                    onChange={(e) => sync(lines.map((x, idx) => idx === i ? { ...x, qty: Number(e.target.value) || 0 } : x))}
                                    className={`w-16 rounded-lg border px-2 py-1.5 text-right tabular-nums ${l.on_hand != null && l.qty > l.on_hand ? 'border-red-400' : 'border-slate-300'}`}
                                />
                                <button type="button" onClick={() => sync(lines.map((x, idx) => idx === i ? { ...x, qty: x.qty + 1 } : x))} aria-label="Increase" className="p-1 rounded border border-slate-200 text-slate-600 hover:bg-slate-50">
                                    <Plus className="w-3.5 h-3.5" />
                                </button>
                            </div>
                            <Select
                                value={l.condition}
                                aria-label={`Condition for ${l.part_number}`}
                                onChange={(e) => sync(lines.map((x, idx) => idx === i ? { ...x, condition: e.target.value } : x))}
                                className="w-28 rounded-lg border border-slate-300 px-2 py-1.5"
                            >
                                <option value="new">New</option>
                                <option value="damaged">Damaged</option>
                                <option value="used">Used</option>
                            </Select>
                            <button type="button" onClick={() => sync(lines.filter((_, idx) => idx !== i))} aria-label="Remove line" className="p-1.5 rounded text-slate-500 hover:text-red-600 hover:bg-red-50">
                                <Trash2 className="w-4 h-4" />
                            </button>
                        </div>
                    ))}
                </div>

                <div className="flex justify-end gap-3">
                    <button type="button" onClick={() => window.history.back()} className="rounded-lg px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100">
                        Cancel
                    </button>
                    <button
                        type="submit"
                        disabled={processing || !data.supplier_id || lines.length === 0}
                        className="rounded-lg bg-orange-700 px-5 py-2.5 text-sm font-medium text-white hover:bg-orange-800 disabled:opacity-40"
                    >
                        {processing ? 'Creating…' : 'Create Return'}
                    </button>
                </div>
            </form>
        </ModuleLayout>
    );
}
