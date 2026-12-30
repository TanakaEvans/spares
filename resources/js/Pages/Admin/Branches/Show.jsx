import { useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import ConfirmDialog from '@/Components/ConfirmDialog';
import FormField from '@/Components/FormField';
import MoneyDisplay from '@/Components/MoneyDisplay';
import MoreFields from '@/Components/MoreFields';
import { Card, crumbs, input, navConfig, primary, quiet } from '@/Components/MyBusiness';
import Select from '@/Components/Select';
import FindRows from '@/Components/FindRows';
import { useCan } from '@/lib/can';

export default function BranchShow({ branch, people, different, figures, unfinished, only, office }) {
    const { can } = useCan();
    const [ask, setAsk] = useState(false);
    const names = ['name', 'code', 'address', 'city', 'phone', 'email', 'bank_name', 'bank_branch_code', 'bank_account_name', 'bank_account_number', 'supplied_by_id', 'price_list_id', 'royalty_pct'];
    const form = useForm(Object.fromEntries(names.map((n) => [n, branch[n] ?? ''])));
    const field = (name, label) => <FormField label={label} htmlFor={`b-${name}`} error={form.errors[name]}><input id={`b-${name}`} value={form.data[name]} onChange={(e) => form.setData(name, e.target.value)} className={input} /></FormField>;
    const work = () => router.post(route('branch.switch'), { to: branch.id }, { onSuccess: () => router.visit(route('dashboard')) });
    return (
        <ModuleLayout heading navConfig={navConfig} title={branch.name} breadcrumbs={crumbs({ label: 'Branches', href: route('admin.branches.index') }, { label: branch.name })}
            actions={branch.open && !only && <button type="button" onClick={work} className={primary}>Work here now</button>}>
            <div className="max-w-3xl space-y-5">
                {!branch.open && <p className="rounded-xl border border-slate-300 bg-slate-100 p-4 text-base font-medium">This branch is closed. Its invoices and history stay.</p>}
                <dl className="grid grid-cols-1 gap-3 sm:grid-cols-3">{[['Sales this month', <MoneyDisplay amount={figures.month} />], ['Different parts in stock', figures.parts], ...(figures.stock_value !== null ? [['What the stock cost', <MoneyDisplay amount={figures.stock_value} />]] : [])].map(([label, value]) => <div key={label} className="rounded-xl border border-slate-200 bg-white p-4"><dt className="text-base text-slate-600">{label}</dt><dd className="text-2xl font-bold">{value}</dd></div>)}</dl>
                <Card title="Details"><form onSubmit={(e) => { e.preventDefault(); form.patch(route('admin.branches.update', branch.id), { preserveScroll: true }); }} className="space-y-4">
                    <fieldset disabled={!can('admin.branches.update')} className="space-y-4"><div className="grid gap-4 md:grid-cols-2">{field('name', 'Name')}{field('phone', 'Phone')}{field('address', 'Address')}{field('city', 'Town')}</div>
                        <MoreFields label="Email, short code and own bank account"><div className="grid gap-4 md:grid-cols-2">{field('email', 'Email')}{field('code', 'Short code')}{field('bank_name', 'Bank')}{field('bank_branch_code', 'Bank branch code')}{field('bank_account_name', 'Account name')}{field('bank_account_number', 'Account number')}</div><p className="mt-2 text-base text-slate-600">Without its own bank account, invoices show the account of the business.</p></MoreFields></fieldset>
                    {can('admin.branches.update') && <button type="submit" disabled={form.processing || !form.isDirty} className={primary}>Save</button>}
                </form></Card>
                {(office.depot || office.franchise) && !only && <Card title="Head office"><form onSubmit={(e) => { e.preventDefault(); form.patch(route('admin.branches.update', branch.id), { preserveScroll: true }); }}>
                    <fieldset disabled={!can('admin.branches.update')} className="grid gap-4 md:grid-cols-2">
                        {office.depot && <FormField label="Its stock comes from" htmlFor="b-from" error={form.errors.supplied_by_id}><Select id="b-from" value={form.data.supplied_by_id} onChange={(e) => form.setData('supplied_by_id', e.target.value)} className={input}><option value="">Its own suppliers</option>{office.stores.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</Select></FormField>}
                        <FormField label="Its prices" htmlFor="b-prices" error={form.errors.price_list_id}><Select id="b-prices" value={form.data.price_list_id} onChange={(e) => form.setData('price_list_id', e.target.value)} className={input}><option value="">The normal prices</option>{office.lists.map((l) => <option key={l.id} value={l.id}>{l.name}</option>)}</Select></FormField>
                        {office.franchise && <FormField label="Franchise fee (% of its sales without VAT)" htmlFor="b-fee" error={form.errors.royalty_pct}><input id="b-fee" type="number" min="0" max="100" step="0.01" value={form.data.royalty_pct} onChange={(e) => form.setData('royalty_pct', e.target.value)} className={input} /></FormField>}
                    </fieldset>{can('admin.branches.update') && <button type="submit" disabled={form.processing || !form.isDirty} className={`${primary} mt-4`}>Save</button>}
                </form></Card>}
                <Card title="People">{people.length === 0 ? <p className="text-base text-slate-600">Only people who work in every branch.</p> : <FindRows><ul className="space-y-1 text-base">{people.map((p) => <li key={p.id}>{can('auth.users.show') ? <Link href={route('auth.users.show', p.id)} className="font-medium text-orange-800 underline">{p.name}</Link> : p.name} <span className="text-slate-600">{p.role}</span></li>)}</ul></FindRows>}</Card>
                <Card title="Rules that are different here">{different.length === 0 ? <p className="text-base text-slate-600">None. This branch follows the whole business.</p> : <ul className="list-inside list-disc text-base">{different.map((d) => <li key={d}>{d}</li>)}</ul>}
                    {can('my-business.rules') && !only && branch.open && <Link href={route('my-business.rules', { branch: branch.id })} className="mt-2 inline-flex min-h-11 items-center text-base font-medium text-orange-800 underline">Rules of this branch</Link>}</Card>
                {can('admin.branches.toggle-status') && !only && <Card title={branch.open ? 'Close this branch' : 'Open it again'}>
                    {!branch.open ? <button type="button" onClick={() => router.patch(route('admin.branches.toggle-status', branch.id))} className={primary}>Open {branch.name} again</button>
                        : branch.main ? <p className="text-base text-slate-700">This is the main branch. To close it, open another branch and press “Make this the main branch” there first.</p> : (
                        <>{unfinished.length > 0 ? <><p className="mb-2 text-base text-slate-700">Finish these first:</p><ul className="mb-3">{unfinished.map((u) => <li key={u.what}><Link href={u.url} className="inline-flex min-h-11 items-center gap-1 text-base font-medium text-orange-800 underline">{u.count} {u.what}</Link></li>)}</ul></> : <p className="mb-3 text-base text-slate-700">Nothing is unfinished. After closing, nobody can sell or buy here. Everything it did stays.</p>}
                            <div className="flex flex-wrap gap-2"><button type="button" disabled={unfinished.length > 0} onClick={() => setAsk(true)} className={`${quiet} text-red-700`}>Close this branch</button>
                                <button type="button" onClick={() => router.post(route('admin.branches.main', branch.id), {}, { preserveScroll: true })} className={quiet}>Make this the main branch</button></div></>)}
                </Card>}
            </div>
            <ConfirmDialog open={ask} destructive title={`Close ${branch.name}?`} message="Count the cash in its till and bank it first: we cannot see that from here." confirmLabel="Close it" onCancel={() => setAsk(false)} onConfirm={() => router.patch(route('admin.branches.toggle-status', branch.id), {}, { onFinish: () => setAsk(false) })} />
        </ModuleLayout>
    );
}
