import { place } from '@/lib/local';
import { Link, router } from '@inertiajs/react';
import navConfig from '@/nav/finance';
import Select from '@/Components/Select';

/** Shared looks of the Money pages. */
export { navConfig };
export { input, primary, quiet, card, Card, useErrors } from '@/Components/MyBusiness';
export const crumbs = (...rest) => [{ label: 'Money', href: '/modules/finance' }, ...rest];
export const day = (d) => (d ? new Date(`${String(d).slice(0, 10)}T00:00:00`).toLocaleDateString(place(), { day: 'numeric', month: 'short', year: 'numeric' }) : '—');

export function Pills({ items, value, onPick, label }) {
    return (
        <div className="flex flex-wrap gap-2" role="group" aria-label={label}>
            {items.map(([key, text]) => (
                <button key={key} type="button" aria-pressed={(value ?? '') === key} onClick={() => onPick(key)}
                    className="min-h-11 rounded-full border border-slate-300 bg-white px-4 text-base text-slate-800 hover:bg-slate-50 aria-pressed:border-orange-700 aria-pressed:bg-orange-700 aria-pressed:text-white">{text}</button>
            ))}
        </div>
    );
}

/** The till, petty cash and takings belong to one branch; this changes which. */
export function BranchPick({ branch, branches, to }) {
    if (branches.length < 2) return null;
    return (
        <label className="flex items-center gap-3 text-base text-slate-700">Branch
            <Select value={branch.id} onChange={(e) => router.get(route(to), { branch_id: e.target.value })} className="min-h-11 rounded-lg border border-slate-300 bg-white px-3 text-base">
                {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
            </Select>
        </label>
    );
}

export function Field({ label, error, hint, children }) {
    return (
        <label className="block"><span className="mb-1 block text-base font-medium text-slate-800">{label}</span>{children}
            {hint && !error && <span className="mt-1 block text-sm text-slate-600">{hint}</span>}
            {error && <span role="alert" className="mt-1 block text-base text-red-700">{error}</span>}
        </label>
    );
}

export function More({ href, children }) {
    return <Link href={href} className="inline-flex min-h-11 items-center font-medium text-orange-800 underline underline-offset-2">{children}</Link>;
}
