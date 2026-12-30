import { Head, useForm } from '@inertiajs/react';
import { FolderTree, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/inventory';
import EntityLink from '@/Components/EntityLink';
import FormField from '@/Components/FormField';
import StatusBadge from '@/Components/StatusBadge';
import TaxFields from '@/Components/TaxFields';
import Select from '@/Components/Select';
import FindRows from '@/Components/FindRows';
import EditType from './EditType';

export default function CategoriesIndex({ categories }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '', code: '', parent_id: '', vat_type: '', hs_code: '',
    });
    const [editing, setEditing] = useState(null);
    const change = (c) => (
        <span className="ml-auto flex items-center gap-3 text-sm text-slate-700">
            {c.vat_type === 'zero' && <span>0% VAT</span>}
            {c.vat_type === 'exempt' && <span>No VAT</span>}
            {c.hs_code && <span className="tabular-nums">HS {c.hs_code}</span>}
            <button type="button" onClick={() => setEditing(c)} aria-label={`Change ${c.name}`} title="Change" className="rounded p-1.5 text-slate-600 hover:bg-slate-200 hover:text-slate-900"><Pencil className="h-4 w-4" /></button>
        </span>
    );

    const roots = categories.filter((c) => !c.parent_id);
    const childrenOf = (id) => categories.filter((c) => c.parent_id === id);
    const input = 'w-full rounded-lg border border-slate-300 px-3 py-2 text-sm';

    function add(e) {
        e.preventDefault();
        post(route('inventory.categories.store'), { preserveScroll: true, onSuccess: () => reset() });
    }

    return (
        <ModuleLayout
            navConfig={navConfig}
            title="Part types"
            breadcrumbs={[
                { label: 'Inventory', href: route('modules.show', 'inventory') },
                { label: "Part types" },
            ]}
        >
            <Head title="Part types" />

            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
                <div className="lg:col-span-2 bg-white rounded-xl shadow-sm border border-slate-100 p-5">
                    <h2 className="text-base font-semibold text-slate-900 mb-3 flex items-center gap-2">
                        <FolderTree className="w-4 h-4" />
                        All part types ({categories.length})
                    </h2>
                    <FindRows><ul className="space-y-0.5 text-sm">
                        {roots.map((root) => (
                            <li key={root.id}>
                                <div className="flex items-center gap-2 py-1.5 px-2 rounded hover:bg-slate-50">
                                    <EntityLink type="category" id={root.id} label={root.name} className="font-semibold" title="Parts of this type" />
                                    <span className="font-mono text-xs text-slate-600">{root.code}</span>
                                    {!root.is_active && <StatusBadge status="inactive" />}
                                    {change(root)}
                                </div>
                                <ul className="ml-5 border-l border-slate-100 pl-3 space-y-0.5">
                                    {childrenOf(root.id).map((child) => (
                                        <li key={child.id}>
                                            <div className="flex items-center gap-2 py-1 px-2 rounded hover:bg-slate-50">
                                                <EntityLink type="category" id={child.id} label={child.name} title="Parts of this type" />
                                                <span className="font-mono text-xs text-slate-500">{child.code}</span>
                                                {change(child)}
                                            </div>
                                            {childrenOf(child.id).length > 0 && (
                                                <ul className="ml-5 border-l border-slate-100 pl-3">
                                                    {childrenOf(child.id).map((g) => (
                                                        <li key={g.id} className="flex items-center gap-2 py-1 px-2 rounded hover:bg-slate-50">
                                                            <EntityLink type="category" id={g.id} label={g.name} muted title="Parts of this type" />
                                                            <span className="font-mono text-xs text-slate-500">{g.code}</span>
                                                            {change(g)}
                                                        </li>
                                                    ))}
                                                </ul>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            </li>
                        ))}
                    </ul></FindRows>
                </div>

                <form onSubmit={add} className="bg-white rounded-xl shadow-sm border border-slate-100 p-5 space-y-4">
                    <h2 className="text-base font-semibold text-slate-900">New part type</h2>
                    <FormField label="Name" htmlFor="cat-name" required error={errors.name}>
                        <input id="cat-name" value={data.name} onChange={(e) => setData('name', e.target.value)} className={input} />
                    </FormField>
                    <FormField label="Code" htmlFor="cat-code" required error={errors.code} help="Unique, e.g. BRK-PAD">
                        <input id="cat-code" value={data.code} onChange={(e) => setData('code', e.target.value.toUpperCase())} className={input} maxLength={20} />
                    </FormField>
                    <FormField label="Under" htmlFor="cat-parent" error={errors.parent_id} help="Leave it to make a main type">
                        <Select id="cat-parent" value={data.parent_id} onChange={(e) => setData('parent_id', e.target.value)} className={input}>
                            <option value="">Nothing: a main type</option>
                            {categories.map((c) => <option key={c.id} value={c.id}>{c.parent_id ? '  ' : ''}{c.name}</option>)}
                        </Select>
                    </FormField>
                    <TaxFields data={data} setData={setData} errors={errors} above="the type above it" />
                    <button
                        type="submit"
                        disabled={processing || !data.name || !data.code}
                        className="w-full inline-flex items-center justify-center gap-2 rounded-lg bg-orange-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-orange-800 disabled:opacity-40"
                    >
                        <Plus className="w-4 h-4" />
                        Add
                    </button>
                </form>
            </div>
            {editing && <EditType key={editing.id} type={editing} onClose={() => setEditing(null)} />}
        </ModuleLayout>
    );
}
