import { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import ConfirmDialog from '@/Components/ConfirmDialog';
import UnsavedChanges from '@/Components/UnsavedChanges';
import { Card, crumbs, navConfig, primary, quiet } from '@/Components/MyBusiness';

export default function RoleShow({ role, groups, mine, may_change: mayChange }) {
    const form = useForm({ answers: {} });
    const [ask, setAsk] = useState(false);
    const lines = groups.flatMap((g) => g.lines);
    const value = (l) => form.data.answers[l.id] ?? l.has === 'yes';
    const flip = (l, on) => {
        const answers = { ...form.data.answers, [l.id]: on };
        if (l.has === (on ? 'yes' : 'no')) delete answers[l.id];
        form.setData('answers', answers);
    };
    const count = Object.keys(form.data.answers).length;
    return (
        <ModuleLayout heading navConfig={navConfig} title={role.name} breadcrumbs={crumbs({ label: 'What each role can do', href: route('auth.roles.index') }, { label: role.name })}>
            <UnsavedChanges when={count > 0 && !form.processing} />
            <div className="max-w-3xl space-y-5">
                <p className="text-base text-slate-700">{role.owner ? 'The owner may do everything. This cannot be changed.' : mine ? 'This is your own role. Somebody else must change it.' : !mayChange ? 'You can look, but this role may do more than you, so you cannot change it.' : `Tick what a ${role.name.toLowerCase()} may do. ${role.people === 1 ? 'One person has' : `${role.people} people have`} this role.`}</p>
                <form onSubmit={(e) => { e.preventDefault(); form.patch(route('auth.roles.update', role.id), { preserveScroll: true, onSuccess: () => form.setData('answers', {}) }); }} className="space-y-5">
                    {groups.map((g) => (
                        <Card key={g.group} title={g.group}><ul>{g.lines.map((l) => (
                            <li key={l.id}><label className={`flex min-h-11 items-center gap-3 rounded-lg px-2 text-base ${mayChange && l.may ? 'cursor-pointer hover:bg-slate-50' : 'text-slate-600'}`}>
                                <input type="checkbox" checked={value(l)} disabled={!mayChange || !l.may} ref={(el) => { if (el) el.indeterminate = l.has === 'part' && form.data.answers[l.id] === undefined; }} onChange={(e) => flip(l, e.target.checked)} className="h-5 w-5 accent-orange-700" />
                                <span>{l.label}{l.has === 'part' && form.data.answers[l.id] === undefined && <span className="text-slate-500"> (some of it)</span>}{mayChange && !l.may && <span className="text-slate-500"> (you may not do this yourself)</span>}</span>
                            </label></li>
                        ))}</ul></Card>
                    ))}
                    {mayChange && <div className="sticky bottom-0 flex flex-wrap items-center gap-3 border-t border-slate-200 bg-slate-50 py-3">
                        <button type="submit" disabled={form.processing || count === 0} className={primary}>{count === 0 ? 'Save' : `Save ${count} ${count === 1 ? 'change' : 'changes'}`}</button>
                        {role.people === 0 && <button type="button" onClick={() => setAsk(true)} className={`${quiet} ml-auto text-red-700`}>Remove this role</button>}
                    </div>}
                </form>
            </div>
            <ConfirmDialog open={ask} destructive title={`Remove ${role.name}?`} confirmLabel="Remove" onCancel={() => setAsk(false)} onConfirm={() => router.delete(route('auth.roles.destroy', role.id))} />
        </ModuleLayout>
    );
}
