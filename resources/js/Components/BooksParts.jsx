import { router } from '@inertiajs/react';
import { Field, input } from '@/Components/MoneyPages';
import Select from '@/Components/Select';

/** From and up to, for a report of the books. */
export function FromTo({ filters, to }) {
    const go = (more) => router.get(route(to), { ...filters, ...more }, { preserveState: true, preserveScroll: true, replace: true });
    return (
        <div className="flex flex-wrap items-center gap-3 text-base text-slate-700">
            <label className="flex items-center gap-2">From <input type="date" value={filters.from} onChange={(e) => e.target.value && go({ from: e.target.value })} className={`${input} w-auto`} /></label>
            <label className="flex items-center gap-2">to <input type="date" min={filters.from} value={filters.to} onChange={(e) => e.target.value && go({ to: e.target.value })} className={`${input} w-auto`} /></label>
        </div>
    );
}

/** The departments of one branch; nothing when departments are not used. */
export function DepartmentPick({ departments, branch, value, onChange, error }) {
    const here = departments.filter((d) => d.branch_id === Number(branch));
    if (here.length === 0) return null;
    return (
        <Field label="Department" error={error}>
            <Select value={value ?? ''} onChange={(e) => onChange(e.target.value ? Number(e.target.value) : null)} className={input}>
                <option value="">None</option>{here.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
            </Select>
        </Field>
    );
}
