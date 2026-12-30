import { Link, useForm } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import FormField from '@/Components/FormField';
import MoreFields from '@/Components/MoreFields';
import UnsavedChanges from '@/Components/UnsavedChanges';
import { Card, crumbs, input, navConfig, primary } from '@/Components/MyBusiness';
import Select from '@/Components/Select';
import { useCan } from '@/lib/can';

export default function BranchCreate({ room, copy, people, companyList, can_workshop: canWorkshop }) {
    const { can } = useCan();
    const form = useForm({ name: '', code: '', address: '', city: '', phone: '', email: '', does: canWorkshop ? 'both' : 'spares', copy_from: copy[0]?.id ?? '', people: [], company_id: Number(new URLSearchParams(window.location.search).get('company')) || (companyList[0]?.id ?? '') });
    const { data, setData, errors } = form;
    const field = (name, label, extra = {}) => <FormField label={label} htmlFor={`b-${name}`} required={extra.required} error={errors[name]} help={extra.help}><input id={`b-${name}`} value={data[name]} onChange={(e) => setData(name, e.target.value)} className={input} /></FormField>;
    const full = room.limit !== null && room.used >= room.limit;
    return (
        <ModuleLayout heading navConfig={navConfig} title="Add a branch" breadcrumbs={crumbs({ label: 'Branches', href: route('admin.branches.index') }, { label: 'Add a branch' })}>
            <UnsavedChanges when={form.isDirty && !form.processing} />
            {full ? (
                <Card className="max-w-3xl"><p className="mb-4 text-lg">Your plan has room for {room.limit} {room.limit === 1 ? 'branch' : 'branches'}, and all are in use. See what one more costs before you decide.</p>
                    {can('my-business.plan') ? <Link href={route('my-business.plan')} className={primary}>See plans and prices</Link> : <p className="text-base">Ask the owner to change the plan.</p>}</Card>
            ) : (
                <form onSubmit={(e) => { e.preventDefault(); form.post(route('admin.branches.store')); }} className="max-w-3xl space-y-5">
                    {companyList.length > 0 && <Card title="Which company is it?"><FormField label="Company" htmlFor="b-company" error={errors.company_id} help="Its name and VAT number are on the papers of this branch. This cannot change later."><Select id="b-company" value={data.company_id} onChange={(e) => setData('company_id', Number(e.target.value))} className={input}>{companyList.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</Select></FormField></Card>}
                    <Card title="The shop"><div className="grid gap-4 md:grid-cols-2">{field('name', 'Name', { required: true })}{field('phone', 'Phone')}{field('address', 'Address')}{field('city', 'Town')}</div>
                        <p className="mt-3 text-base text-slate-600">This address and phone are printed on slips and invoices of this branch.</p>
                        <MoreFields label="Email and short code"><div className="grid gap-4 md:grid-cols-2">{field('email', 'Email')}{field('code', 'Short code', { help: 'Leave empty and we make one.' })}</div></MoreFields></Card>
                    {<Card title="What does this branch do?"><div className="flex flex-wrap gap-2">{[['spares', 'Sells parts'], ['both', 'Sells parts and repairs cars'], ['store', 'Only keeps stock for the other branches']].filter(([key]) => canWorkshop || key !== 'both').map(([key, label]) => (
                        <label key={key} className={`flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border px-4 text-base ${data.does === key ? 'border-orange-700 bg-orange-50' : 'border-slate-300'}`}><input type="radio" name="does" checked={data.does === key} onChange={() => setData('does', key)} className="h-5 w-5 accent-orange-700" />{label}</label>))}</div></Card>}
                    {copy.length > 0 && <Card title="Rules and settings"><FormField label="Start with the same as" htmlFor="b-copy" help="You can change them for this branch later."><Select id="b-copy" value={data.copy_from} onChange={(e) => setData('copy_from', e.target.value)} className={input}>{copy.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}<option value="">The whole business, nothing special</option></Select></FormField></Card>}
                    {people.length > 0 && <Card title="Who works there?"><ul>{people.map((p) => (
                        <li key={p.id}><label className="flex min-h-11 items-center gap-3 text-base"><input type="checkbox" checked={data.people.includes(p.id)} onChange={() => setData('people', data.people.includes(p.id) ? data.people.filter((i) => i !== p.id) : [...data.people, p.id])} className="h-5 w-5 accent-orange-700" />{p.name} <span className="text-slate-600">{p.role}</span></label></li>))}</ul></Card>}
                    <button type="submit" disabled={form.processing || !data.name} className={primary}>Open this branch</button>
                </form>
            )}
        </ModuleLayout>
    );
}
