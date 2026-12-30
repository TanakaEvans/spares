import { Link, router, useForm } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import FormField from '@/Components/FormField';
import MoreFields from '@/Components/MoreFields';
import UnsavedChanges from '@/Components/UnsavedChanges';
import { Card, crumbs, input, navConfig, primary, quiet } from '@/Components/MyBusiness';
import Select from '@/Components/Select';
import { useCan } from '@/lib/can';

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
const FIELDS = ['name', 'trading_name', 'short_code', 'registration_number', 'tax_number', 'vat_number', 'phone', 'email', 'address', 'city', 'postal_code', 'bank_name', 'bank_branch_code', 'bank_account_name', 'bank_account_number'];

/** Add a company, or change one. */
export default function CompanyForm({ one, yearStarts, branchList = [] }) {
    const { can } = useCan();
    const form = useForm({ ...Object.fromEntries(FIELDS.map((f) => [f, one?.[f] ?? ''])), ...(one ? {} : { year_starts: yearStarts }) });
    const { data, setData, errors } = form;
    const may = can(one ? 'admin.companies.update' : 'admin.companies.store');
    const field = (name, label, extra = {}) => <FormField label={label} htmlFor={`c-${name}`} required={extra.required} error={errors[name]} help={extra.help}><input id={`c-${name}`} value={data[name]} disabled={!may} onChange={(e) => setData(name, e.target.value)} className={input} /></FormField>;
    const title = one ? one.name : 'Add a company';
    const save = (e) => { e.preventDefault(); one ? form.patch(route('admin.companies.update', one.id), { onSuccess: () => form.setDefaults() }) : form.post(route('admin.companies.store')); };

    return (
        <ModuleLayout heading navConfig={navConfig} title={title} breadcrumbs={crumbs({ label: 'Companies', href: route('admin.companies.index') }, { label: title })}>
            <UnsavedChanges when={form.isDirty && !form.processing} />
            <form onSubmit={save} className="max-w-3xl space-y-5">
                <Card title="Name and numbers"><div className="grid gap-4 md:grid-cols-2">
                    {field('name', 'Registered name', { required: true, help: 'Printed on its invoices.' })}{field('trading_name', 'Trading name')}
                    {field('vat_number', 'VAT number')}{field('registration_number', 'Registration number')}{field('tax_number', 'Tax number')}
                    {one ? one.short_code && <div><p className="text-base font-medium text-slate-900">Its numbers start with</p><p className="mt-2 text-base">{one.short_code}</p></div>
                        : field('short_code', 'Short code', { help: 'In front of its invoice numbers, like NAP-INV-0001. Leave empty and we make one. It cannot change later.' })}
                </div></Card>
                {!one && <Card title="Its year in the books"><FormField label="The year starts in" htmlFor="c-year" error={errors.year_starts}><Select id="c-year" value={data.year_starts} onChange={(e) => setData('year_starts', Number(e.target.value))} className={input}>{MONTHS.map((m, i) => <option key={m} value={i + 1}>{m}</option>)}</Select></FormField></Card>}
                <Card title="Where to reach it"><div className="grid gap-4 md:grid-cols-2">{field('phone', 'Phone')}{field('email', 'Email')}{field('address', 'Address')}{field('city', 'Town')}</div>
                    <p className="mt-3 text-base text-slate-600">A branch can have its own address and phone.</p></Card>
                <Card><MoreFields label="Bank details for invoices"><div className="grid gap-4 md:grid-cols-2">{field('bank_name', 'Bank')}{field('bank_branch_code', 'Bank branch code')}{field('bank_account_name', 'Account name')}{field('bank_account_number', 'Account number')}</div></MoreFields></Card>
                {may && <button type="submit" disabled={form.processing || !data.name} className={primary}>{one ? 'Save' : 'Add this company'}</button>}
            </form>
            {one && <div className="mt-5 max-w-3xl space-y-5">
                {can('admin.companies.logo') && <Card title="Logo"><div className="flex flex-wrap items-center gap-4">{one.logo_url && <img src={one.logo_url} alt={`Logo of ${one.name}`} className="h-16 w-auto" />}
                    <label className={`${quiet} cursor-pointer`}>Choose a picture<input type="file" accept="image/*" className="sr-only" onChange={(e) => e.target.files[0] && router.post(route('admin.companies.logo', one.id), { logo: e.target.files[0] }, { forceFormData: true, preserveScroll: true })} /></label></div>{errors.logo && <p className="mt-2 text-base text-red-700">{errors.logo}</p>}</Card>}
                <Card title="Branches"><ul className="mb-3 space-y-1 text-base">{branchList.map((b) => <li key={b.id}><Link href={route('admin.branches.show', b.id)} className="text-orange-800 underline">{b.name}</Link>{b.status !== 'active' && ' (closed)'}</li>)}</ul>
                    {can('admin.branches.create') && <Link href={route('admin.branches.create', { company: one.id })} className={branchList.length ? quiet : primary}>Open a branch for this company</Link>}</Card>
            </div>}
        </ModuleLayout>
    );
}
