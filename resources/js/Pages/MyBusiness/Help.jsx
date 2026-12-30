import { Link, router, useForm, usePage } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import FormField from '@/Components/FormField';
import StatusBadge from '@/Components/StatusBadge';
import navConfig from '@/nav/system-admin';

export default function Help({ screen, mine, code, practice }) {
    const { auth } = usePage().props;
    const owner = auth.user?.roles?.some((r) => (r.name ?? r) === 'Superuser');
    const go = (fresh) => router.post(route('help.practice'), { fresh });
    const { data, setData, post, processing, errors, reset } = useForm({ message: code ? `Code ${code}. ` : '', screen, contact: auth.user?.email ?? '' });
    return (
        <ModuleLayout navConfig={navConfig} title="Ask for help" breadcrumbs={[{ label: 'Ask for help' }]}>
            <h1 className="mb-1 text-2xl font-semibold text-slate-900">Ask SparesPro for help</h1>
            <p className="mb-5 text-base text-slate-600">Write what you wanted to do and what happened. We also get the screen you came from and the result of your last System check, but none of your figures.</p>
            <form className="max-w-2xl space-y-4 rounded-xl border border-slate-200 bg-white p-5" onSubmit={(e) => { e.preventDefault(); post(route('help.send'), { preserveScroll: true, onSuccess: () => reset('message') }); }}>
                <FormField label="What do you need?" error={errors.message} required><textarea autoFocus rows={5} required value={data.message} onChange={(e) => setData('message', e.target.value)} className="block w-full rounded-lg border border-slate-400 bg-white px-3 py-2 text-base" /></FormField>
                <FormField label="Phone or email for our answer" error={errors.contact}><input value={data.contact} onChange={(e) => setData('contact', e.target.value)} className="block w-full rounded-lg border border-slate-400 bg-white px-3 py-2 text-base" /></FormField>
                <button disabled={processing} className="min-h-11 rounded-lg bg-orange-700 px-6 text-base font-medium text-white hover:bg-orange-800 disabled:opacity-50">Send</button>
            </form>
            <div className="mt-6 grid max-w-2xl gap-4 sm:grid-cols-2">
                {practice && <section className="rounded-xl border border-slate-200 bg-white p-5"><h2 className="text-lg font-semibold">Practise first</h2><p className="my-2 text-base text-slate-600">A shop with made-up parts and people. Nothing you do there touches your real books.</p>
                    <button type="button" onClick={() => go(false)} className="min-h-11 rounded-lg border border-slate-400 bg-white px-4 text-base font-medium hover:bg-slate-50">Open the practice shop</button>
                    {practice.made && owner && <button type="button" onClick={() => go(true)} className="mt-2 block min-h-11 text-base font-medium underline">Start again with a fresh one</button>}</section>}
                <section className="rounded-xl border border-slate-200 bg-white p-5"><h2 className="text-lg font-semibold">Read</h2><ul className="mt-2 space-y-2 text-base font-medium"><li><Link href={route('guide.index')} className="underline">How to do every job, step by step</Link></li><li><Link href={route('help.whats-new')} className="underline">What's new</Link></li></ul></section>
            </div>
            {mine.length > 0 && <section className="mt-6 max-w-2xl space-y-3"><h2 className="text-lg font-semibold">Asked before</h2>{mine.map((r) => (
                <div key={r.id} className="rounded-xl border border-slate-200 bg-white p-4"><p className="mb-1 flex items-center gap-2 text-sm text-slate-600"><StatusBadge status={r.status} />{r.person}, {r.when}</p><p className="whitespace-pre-line">{r.message}</p>{r.answer && <p className="mt-2 whitespace-pre-line rounded-lg bg-green-50 p-3">{r.answer}</p>}</div>
            ))}</section>}
        </ModuleLayout>
    );
}
