import { Head, Link, useForm } from '@inertiajs/react';
import { CarFront, Store, Wrench } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/system-admin';
import UnsavedChanges from '@/Components/UnsavedChanges';

const TYPES = [
    { key: 'spares', label: 'Spares shop', text: 'We sell parts over the counter.', icon: Store },
    { key: 'both', label: 'Spares shop and workshop', text: 'We sell parts and repair cars.', icon: CarFront },
    { key: 'workshop', label: 'Workshop', text: 'We repair cars and keep parts for our own jobs.', icon: Wrench },
];

export default function BusinessProfile({ type, branch, branches, switches }) {
    const form = useForm({ type, branch_id: branch?.id ?? null, on: switches.filter((s) => s.on).map((s) => s.key) });
    const { data, setData, errors, processing } = form;
    const groups = [...new Set(switches.map((s) => s.group))];
    const isOn = (key) => data.on.includes(key);
    const tab = (active) => `inline-flex min-h-10 items-center rounded-full border px-4 text-sm font-medium ${active ? 'border-orange-700 bg-orange-700 text-white' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'}`;

    /** A new type of business brings its usual switches; the owner can still change them. */
    function choose(next) {
        setData({ ...data, type: next, on: switches.filter((s) => s.defaults[next]).map((s) => s.key) });
    }

    function save(e) {
        e.preventDefault();
        form.put(route('admin.business-profile.update'), { preserveScroll: true, onSuccess: () => form.setDefaults() });
    }

    return (
        <ModuleLayout navConfig={navConfig} title="What we do" breadcrumbs={[{ label: 'My business', href: route('modules.show', 'system-admin') }, { label: 'What we do' }]}>
            <Head title="What we do" />
            <UnsavedChanges when={form.isDirty} />
            <form onSubmit={save} key={branch?.id ?? 'all'} className="max-w-4xl space-y-6">
                {branches.length > 1 && (
                    <nav className="flex flex-wrap gap-2" aria-label="Branch">
                        <Link href={route('admin.business-profile.index')} className={tab(!branch)}>The whole business</Link>
                        {branches.map((b) => <Link key={b.id} href={route('admin.business-profile.index', { branch: b.id })} className={tab(branch?.id === b.id)}>{b.name}</Link>)}
                    </nav>
                )}

                {branch ? (
                    <p className="text-base text-slate-700">What is different at <strong>{branch.name}</strong>? Everything else follows the whole business.</p>
                ) : (
                    <fieldset>
                        <legend className="mb-3 text-lg font-semibold text-slate-900">What does your business do?</legend>
                        <div className="grid gap-3 md:grid-cols-3">
                            {TYPES.map(({ key, label, text, icon: Icon }) => (
                                <label key={key} className={`cursor-pointer rounded-xl border-2 bg-white p-5 focus-within:ring-2 focus-within:ring-orange-400 ${data.type === key ? 'border-orange-700' : 'border-slate-200 hover:border-slate-400'}`}>
                                    <input type="radio" name="type" value={key} checked={data.type === key} onChange={() => choose(key)} className="sr-only" />
                                    <Icon className={`mb-3 h-8 w-8 ${data.type === key ? 'text-orange-700' : 'text-slate-500'}`} />
                                    <span className="block text-base font-semibold text-slate-900">{label}</span>
                                    <span className="mt-1 block text-sm text-slate-600">{text}</span>
                                </label>
                            ))}
                        </div>
                    </fieldset>
                )}

                <div className="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white">
                    {groups.map((group) => (
                        <fieldset key={group} className="p-5">
                            <legend className="float-left mb-2 w-full text-sm font-semibold text-slate-600">{group}</legend>
                            <div className="clear-both space-y-1">
                                {switches.filter((s) => s.group === group).map((s) => {
                                    const parentOff = s.requires.some((r) => switches.some((x) => x.key === r) && !isOn(r));
                                    return (
                                        <div key={s.key}>
                                            <label className={`flex min-h-11 items-center gap-3 text-base ${parentOff || !s.in_plan ? 'text-slate-500' : 'text-slate-800'}`}>
                                                <input type="checkbox" checked={isOn(s.key) && !parentOff && s.in_plan} disabled={parentOff || !s.in_plan}
                                                    onChange={(e) => setData('on', e.target.checked ? [...data.on, s.key] : data.on.filter((k) => k !== s.key))}
                                                    className="h-5 w-5 rounded border-slate-400 text-orange-700 focus:ring-orange-500" />
                                                {s.label}{!s.in_plan && <span className="text-sm">(not in your plan)</span>}
                                            </label>
                                            {s.help && <p className="ml-8 text-sm text-slate-600">{s.help}</p>}
                                            {errors[`on.${s.key}`] && <p role="alert" className="ml-8 text-sm font-medium text-red-700">{errors[`on.${s.key}`]}</p>}
                                        </div>
                                    );
                                })}
                            </div>
                        </fieldset>
                    ))}
                </div>

                <div className="flex flex-wrap items-center gap-4">
                    <button type="submit" disabled={processing || !form.isDirty} className="min-h-11 rounded-lg bg-orange-700 px-6 text-base font-medium text-white hover:bg-orange-800 disabled:opacity-40">{processing ? 'Saving…' : 'Save'}</button>
                    <p className="text-sm text-slate-600">Switching something off only hides it. Nothing is deleted.</p>
                </div>
            </form>
        </ModuleLayout>
    );
}
