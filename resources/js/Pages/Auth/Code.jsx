import { Head, Link, useForm, usePage } from '@inertiajs/react';

/** After the password: the six numbers from the phone. */
export default function Code() {
    const { company, flash = {} } = usePage().props;
    const { data, setData, post, processing, errors } = useForm({ code: '' });
    return (
        <main className="flex min-h-screen items-center justify-center bg-slate-100 px-4 py-10">
            <Head title="Code from your phone" />
            <form className="w-full max-w-md rounded-xl bg-white p-8" onSubmit={(e) => { e.preventDefault(); post(route('login.code.check'), { onError: () => setData('code', '') }); }}>
                {company?.logo_url && <img src={company.logo_url} alt="" className="mb-4 h-14 w-14 rounded-lg object-cover" />}
                <h1 className="text-2xl font-semibold text-slate-900">Code from your phone</h1>
                <p className="mt-2 text-base text-slate-700">Open the authenticator app on your phone and type the six numbers. Without your phone, type one of your recovery codes.</p>
                {flash.error && <p role="alert" className="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-base text-red-800">{flash.error}</p>}
                <label className="mt-6 block text-base font-medium text-slate-900">Code
                    <input autoFocus required autoComplete="one-time-code" value={data.code} onChange={(e) => setData('code', e.target.value)} className="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-3 text-xl tracking-widest text-slate-900" />
                </label>
                {errors.code && <p role="alert" className="mt-1 text-sm text-red-700">{errors.code}</p>}
                <button type="submit" disabled={processing} className="mt-6 w-full rounded-lg bg-orange-700 px-4 py-3 text-base font-medium text-white hover:bg-orange-800 disabled:opacity-60">Sign in</button>
                <p className="mt-6 text-base text-slate-700">Phone and codes both lost? Ask the owner or manager of your shop. <Link href={route('login')} className="font-medium text-orange-800 underline">Back</Link></p>
            </form>
        </main>
    );
}
