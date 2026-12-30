import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import { crumbs, navConfig, primary, quiet, useErrors } from '@/Components/MyBusiness';
import Select from '@/Components/Select';
import { place } from '@/lib/local';
import { useCan } from '@/lib/can';
import { usePage } from '@inertiajs/react';

/** Who else must say yes above an amount, the smallest first. */
function Steps({ rule, branch, who, mayChange }) {
    const { currency } = usePage().props;
    const errors = useErrors();
    const [adding, setAdding] = useState(false);
    const [data, setData] = useState({ above: '', who: '' });
    const unit = rule.type === 'percent' ? '%' : '';
    const amount = (n) => (unit ? `${n}%` : `${currency?.symbol} ${Number(n).toLocaleString(place())}`);
    const save = (e) => { e.preventDefault(); router.post(route('my-business.rules.steps.store'), { rule: rule.key, branch_id: branch?.id ?? null, ...data }, { preserveScroll: true, onSuccess: () => { setAdding(false); setData({ above: '', who: '' }); } }); };
    const box = 'min-h-11 rounded-lg border border-slate-300 bg-white px-3 text-base';
    return (
        <div className="mt-1">
            {rule.steps.length > 0 && <ol className="divide-y divide-slate-200">{rule.steps.map((s, i) => <li key={s.id} className="flex flex-wrap items-center gap-3 py-1 text-slate-800"><span>{i === 0 ? 'Above' : 'Then, above'} {amount(s.above)}: {s.who}</span>
                {mayChange && <button type="button" onClick={() => router.delete(route('my-business.rules.steps.destroy', s.id), { preserveScroll: true })} className="min-h-11 text-orange-800 underline">Take away</button>}</li>)}</ol>}
            {mayChange && !adding && <button type="button" onClick={() => setAdding(true)} className="min-h-11 font-medium text-orange-800 underline">{rule.steps.length ? 'Add another step' : 'Choose exactly who must say yes'}</button>}
            {adding && <form onSubmit={save} className="flex flex-wrap items-end gap-3 py-2">
                <label>{rule.key === 'low_price' ? 'More than this many % under the lowest' : `Above (${unit || currency?.symbol})`}<input type="number" min="0" step="any" required value={data.above} onChange={(e) => setData({ ...data, above: e.target.value })} className={`mt-1 block w-36 ${box}`} /></label>
                <label>Must say yes<Select required value={data.who} onChange={(e) => setData({ ...data, who: e.target.value })} className={`mt-1 block w-56 ${box}`}><option value="">Choose</option>{who.map((w) => <option key={w.id} value={w.id}>{w.name}</option>)}</Select></label>
                <button type="submit" className={quiet}>Save</button><button type="button" onClick={() => setAdding(false)} className="min-h-11 text-slate-700 underline">Cancel</button>
                {(errors.who || errors.above) && <p role="alert" className="basis-full text-red-700">{errors.who || errors.above}</p>}
            </form>}
        </div>
    );
}

function Rule({ rule, branch, mayChange, who }) {
    const { currency } = usePage().props;
    const errors = useErrors();
    const [value, setValue] = useState(String(rule.value ?? ''));
    const [on, setOn] = useState(rule.on);
    const [sent, setSent] = useState(false);
    const changed = (rule.type && Number(value) !== Number(rule.value)) || on !== rule.on;
    const [before, after] = rule.sentence.split('{value}');
    const locked = !mayChange || (branch && !rule.per_branch);
    const save = (extra = {}) => { setSent(true); router.put(route('my-business.rules.update'), { key: rule.key, value, on, branch_id: branch?.id ?? null, ...extra }, { preserveScroll: true, preserveState: extra.same ? false : true }); };

    return (
        <li className="py-5 first:pt-0 last:pb-0">
            <div className="flex flex-wrap items-center gap-x-4 gap-y-3">
                <label className={`flex min-w-0 flex-1 basis-80 items-start gap-3 text-lg ${on ? 'text-slate-900' : 'text-slate-500'}`}>
                    {rule.can_switch ? <input type="checkbox" checked={on} disabled={locked} onChange={(e) => setOn(e.target.checked)} aria-label={`Use this rule: ${rule.sentence.replace('{value}', value)}`} className="mt-3 h-5 w-5 shrink-0 accent-orange-700" /> : <span className="w-5 shrink-0" />}
                    <span className="leading-[2.75rem]">{before}
                        {rule.type === 'money' && <span className="font-semibold">{currency?.symbol} </span>}
                        {rule.type && <input type="number" min="0" step="any" value={value} disabled={locked || !on} onChange={(e) => setValue(e.target.value)} aria-label="Value" className="mx-1 h-11 w-28 rounded-lg border border-slate-300 px-2 text-center text-lg font-semibold tabular-nums disabled:bg-slate-100" />}
                        {rule.type === 'percent' && <span className="font-semibold">%</span>}{after}</span>
                </label>
                {changed && !locked && <button type="button" onClick={() => save()} disabled={rule.type !== null && value === ''} className={primary}>Save</button>}
            </div>
            <div className="ml-8 text-base text-slate-600">
                {rule.who && on && !rule.steps?.length && <p>Who may approve: {rule.who.join(', ')}.</p>}
                {rule.steps && on && <Steps rule={rule} branch={branch} who={who} mayChange={mayChange} />}
                {branch && !rule.per_branch && <p>This is the same for the whole business.</p>}
                {branch && rule.own && mayChange && <button type="button" onClick={() => save({ same: true })} className="min-h-11 font-medium text-orange-800 underline">Only for {branch.name}. Follow the whole business again</button>}
                {sent && changed && errors.value && <p role="alert" className="text-red-700">{errors.value}</p>}
            </div>
        </li>
    );
}

export default function Rules({ rules, branch, branches, who }) {
    const { can } = useCan();
    const groups = [...new Set(rules.map((r) => r.group))];
    const tab = 'aria-[current]:border-orange-700 aria-[current]:bg-orange-700 aria-[current]:text-white';
    return (
        <ModuleLayout navConfig={navConfig} title="Rules" breadcrumbs={crumbs({ label: 'Rules' })}>
            <div className="max-w-4xl space-y-6">
                {branches.length > 1 && <nav className="flex flex-wrap gap-2" aria-label="Branch">
                    <Link href={route('my-business.rules')} aria-current={!branch ? 'true' : undefined} className={`${quiet} ${tab}`}>The whole business</Link>
                    {branches.map((b) => <Link key={b.id} href={route('my-business.rules', { branch: b.id })} aria-current={branch?.id === b.id ? 'true' : undefined} className={`${quiet} ${tab}`}>{b.name}</Link>)}
                </nav>}
                {groups.map((g) => (
                    <section key={g} className="rounded-xl border border-slate-200 bg-white p-5"><h2 className="mb-3 text-base font-semibold text-slate-600">{g}</h2>
                        <ul className="divide-y divide-slate-200">{rules.filter((r) => r.group === g).map((r) => <Rule key={`${r.key}-${branch?.id ?? 0}-${r.value}-${r.on}`} rule={r} branch={branch} who={who} mayChange={can('my-business.rules.update')} />)}</ul></section>
                ))}
                {can('admin.settings.index') && <p className="text-base text-slate-600">VAT, rounding and other details are under <Link href={route('admin.settings.index')} className="font-medium text-orange-800 underline">All settings</Link>.</p>}
            </div>
        </ModuleLayout>
    );
}
