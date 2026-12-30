import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { Action, Card, Fields, Layout, Table, input, price } from './kit';
import Select from '@/Components/Select';

function PlanForm({ plan, features, limitNames, onDone }) {
    const v = plan?.current;
    const { data, setData, post, processing, errors } = useForm({
        name: plan?.name ?? '', description: plan?.description ?? '', public: plan?.public ?? false, active: plan?.active ?? true,
        price_month: v?.price_month ?? '', price_year: v?.price_year ?? '', price_branch: v?.price_branch ?? 0, price_user: v?.price_user ?? 0, included_branches: v?.included_branches ?? 1, included_users: v?.included_users ?? 3, trial_days: v?.trial_days ?? '',
        features: Object.fromEntries(Object.keys(features).map((k) => [k, v?.features[k] ?? 'on'])), limits: Object.fromEntries(Object.keys(limitNames).map((k) => [k, v?.limits?.[k] ?? ''])), reason: '',
    });
    const n = (name, label) => ({ name, label, type: 'number', required: true });
    return (
        <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); post(route('plans.publish', plan?.id), { preserveScroll: true, onSuccess: onDone }); }}>
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <Fields data={data} setData={setData} errors={errors} fields={[{ name: 'name', label: 'Name', required: true }, { name: 'description', label: 'For whom' }, n('price_month', 'Price a month (before VAT)'), n('price_year', 'Price a year'), n('included_branches', 'Branches in the price'), n('price_branch', 'Each extra branch a month'), n('included_users', 'People in the price'), n('price_user', 'Each extra person a month'), { name: 'trial_days', label: 'Trial days (empty: the rule)', type: 'number' }, { name: 'public', label: 'Everybody can choose it', type: 'checkbox' }, { name: 'active', label: 'For sale', type: 'checkbox' }]} />
            </div>
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">{Object.entries(limitNames).map(([k, l]) => <label key={k} className="text-sm font-medium">Most: {l}<input type="number" min="1" value={data.limits[k]} placeholder="No limit" onChange={(e) => setData('limits', { ...data.limits, [k]: e.target.value })} className={input} /></label>)}</div>
            <div className="grid gap-x-8 gap-y-1 lg:grid-cols-2">{Object.entries(features).map(([k, f]) => <label key={k} className="flex items-center gap-3"><Select value={data.features[k]} onChange={(e) => setData('features', { ...data.features, [k]: e.target.value })} className={`${input} !w-36 shrink-0`}><option value="on">In the plan</option><option value="addon">Add-on</option><option value="no">Not sold</option></Select>{f.label}</label>)}</div>
            <Fields data={data} setData={setData} errors={errors} fields={[{ name: 'reason', label: 'Why this change?', required: true }]} />
            <button disabled={processing} className="min-h-11 rounded-lg bg-orange-700 px-6 font-medium text-white">Publish</button><span className="ml-3 text-slate-600">Customers who have this plan keep their price and contents.</span>
        </form>
    );
}

export default function Plans({ plans, addons, codes, features, limitNames }) {
    const [open, setOpen] = useState(null);
    const addonFields = (a) => [{ name: 'name', label: 'Name', value: a?.name, required: true }, { name: 'description', label: 'What it does', value: a?.description }, { name: 'price_month', label: 'Price a month', type: 'number', value: a?.price_month, required: true }, { name: 'active', label: 'For sale', type: 'checkbox', value: a?.active ?? true }];
    return (
        <Layout title="Plans and add-ons" actions={<button type="button" onClick={() => setOpen(open === 'new' ? null : 'new')} className="min-h-10 rounded-lg bg-orange-700 px-4 font-medium text-white">New plan</button>}>
            <div className="space-y-4">
                {open === 'new' && <Card title="New plan"><PlanForm features={features} limitNames={limitNames} onDone={() => setOpen(null)} /></Card>}
                {plans.map((p) => (
                    <Card key={p.id} title={p.name} actions={<button type="button" onClick={() => setOpen(open === p.id ? null : p.id)} className="min-h-10 rounded-lg border border-slate-300 px-4">{open === p.id ? 'Close' : 'Change'}</button>}>
                        <p className="mb-2 text-slate-700">{p.description} · {p.public ? 'on the price page' : 'hidden'}{!p.active && ' · not for sale'}</p>
                        <Table head={['Version', 'Price a month', 'Customers', 'Since']} rows={p.versions.map((v) => [v.version, price(v.price), v.customers, v.since])} />
                        {open === p.id && <div className="mt-5 border-t border-slate-200 pt-5"><PlanForm plan={p} features={features} limitNames={limitNames} onDone={() => setOpen(null)} /></div>}
                    </Card>
                ))}
                <Card title="Add-ons" actions={<Action label="New add-on" url={route('plans.addon')} fields={[...addonFields(), { name: 'one', label: 'Feature it opens', type: 'select', options: Object.entries(features).map(([k, f]) => [k, f.label]) }]} />}>
                    <Table head={['Name', 'What it does', 'Price a month', '']} rows={addons.map((a) => [a.name, a.description, price(a.price_month), <Action label="Change" url={route('plans.addon', a.id)} fields={addonFields(a)} fixed={{ features: a.features, limits: a.limits ?? {} }} />])} />
                </Card>
                <Card title="Discount codes" actions={<Action label="New code" url={route('plans.code')} fields={[{ name: 'code', label: 'Code', required: true }, { name: 'percent', label: 'Percent', type: 'number', required: true }, { name: 'months', label: 'Months', type: 'number', required: true }, { name: 'max_uses', label: 'How many times (empty: always)', type: 'number' }, { name: 'expires_on', label: 'Last day', type: 'date' }]} />}>
                    <Table head={['Code', 'Discount', 'Months', 'Used']} rows={codes.map((c) => [c.code, `${c.percent}%`, c.months, `${c.used}${c.max_uses ? ` of ${c.max_uses}` : ''}`])} />
                </Card>
            </div>
        </Layout>
    );
}
