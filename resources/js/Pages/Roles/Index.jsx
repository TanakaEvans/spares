import { useState } from 'react';
import { Link, useForm } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import FormField from '@/Components/FormField';
import { Card, crumbs, input, navConfig, primary, quiet } from '@/Components/MyBusiness';
import Select from '@/Components/Select';
import FindRows from '@/Components/FindRows';
import { useCan } from '@/lib/can';

export default function RolesIndex({ roles }) {
    const { can } = useCan();
    const [adding, setAdding] = useState(false);
    const form = useForm({ name: '', copy_from: '', description: '' });
    return (
        <ModuleLayout navConfig={navConfig} title="What each role can do" breadcrumbs={crumbs({ label: 'What each role can do' })}
            actions={can('auth.roles.store') && !adding && <button type="button" onClick={() => setAdding(true)} className={primary}>Make a new role</button>}>
            <div className="max-w-3xl space-y-5">
                {adding && <Card title="A new role"><form onSubmit={(e) => { e.preventDefault(); form.post(route('auth.roles.store')); }} className="space-y-4">
                    <FormField label="Name" htmlFor="r-name" required error={form.errors.name}><input id="r-name" autoFocus value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} placeholder="Senior cashier" className={input} /></FormField>
                    <FormField label="Start as a copy of" htmlFor="r-copy" required error={form.errors.copy_from} help="You change it on the next page."><Select id="r-copy" value={form.data.copy_from} onChange={(e) => form.setData('copy_from', e.target.value)} className={input}><option value="">Choose…</option>{roles.filter((r) => r.key !== 'Superuser').map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}</Select></FormField>
                    <div className="flex gap-2"><button type="submit" disabled={form.processing || !form.data.name || !form.data.copy_from} className={primary}>Make it</button><button type="button" onClick={() => setAdding(false)} className={quiet}>Cancel</button></div>
                </form></Card>}
                <FindRows><ul className="divide-y divide-slate-200 rounded-xl border border-slate-200 bg-white">{roles.map((r) => (
                    <li key={r.id}><Link href={route('auth.roles.show', r.id)} className="flex items-center gap-4 p-4 hover:bg-slate-50"><span className="flex-1"><strong className="block text-lg text-orange-800 underline">{r.name}</strong><span className="text-base text-slate-600">{r.description}</span></span><span className="text-base text-slate-700">{r.people === 1 ? '1 person' : `${r.people} people`}</span></Link></li>
                ))}</ul></FindRows>
            </div>
        </ModuleLayout>
    );
}
