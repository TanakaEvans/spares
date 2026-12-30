import { useForm } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import UnsavedChanges from '@/Components/UnsavedChanges';
import PersonFields from '@/Components/PersonFields';
import { Card, crumbs, navConfig, primary } from '@/Components/MyBusiness';

const WAYS = [
    { key: 'link', label: 'Give me a link to send', text: 'Send it by WhatsApp or SMS. They choose their own password.' },
    { key: 'email', label: 'Send an email', text: 'They get the link by email.' },
    { key: 'password', label: 'Print a first password', text: 'For somebody without a smartphone. They choose their own when they sign in.' },
];

export default function PersonCreate({ person, roles, branches }) {
    const home = person.home && branches.some((b) => b.id === person.home) ? person.home : branches[0]?.id;
    const form = useForm({ name: person.name, email: person.email ?? '', username: '', role_id: '', branches: home ? [home] : [], home, how: 'link', employee_id: person.employee_id });
    return (
        <ModuleLayout heading navConfig={navConfig} title="Add a person" breadcrumbs={crumbs({ label: 'People', href: route('auth.users.index') }, { label: 'Add a person' })}>
            <UnsavedChanges when={form.isDirty && !form.processing} />
            <form onSubmit={(e) => { e.preventDefault(); form.post(route('auth.users.store')); }} className="max-w-3xl space-y-5">
                <Card><PersonFields form={form} roles={roles} branches={branches} emailNeeded={form.data.how === 'email'} /></Card>
                <Card title="How do they get in the first time?"><div className="space-y-2">{WAYS.map((w) => (
                    <label key={w.key} className={`flex cursor-pointer items-start gap-3 rounded-lg border p-4 ${form.data.how === w.key ? 'border-orange-700 bg-orange-50' : 'border-slate-300'}`}>
                        <input type="radio" name="how" checked={form.data.how === w.key} onChange={() => form.setData('how', w.key)} className="mt-1 h-5 w-5 accent-orange-700" /><span><strong className="block text-base">{w.label}</strong><span className="text-base text-slate-600">{w.text}</span></span></label>
                ))}</div></Card>
                <button type="submit" disabled={form.processing || !form.data.name || !form.data.role_id} className={primary}>Add this person</button>
            </form>
        </ModuleLayout>
    );
}
