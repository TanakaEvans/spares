import { Head, useForm, usePage } from '@inertiajs/react';

/** Where a one-time link lands: choose your own password and start. */
export default function Welcome({ token, valid, person }) {
    const { company } = usePage().props;
    const name = company?.trading_name || company?.name || 'SparesPro';
    const { data, setData, post, processing, errors } = useForm({ password: '', password_confirmation: '' });
    const field = 'mt-1 block w-full rounded-lg border border-slate-300 px-3 py-3 text-base text-slate-900 focus:border-orange-600 focus:outline-none focus:ring-2 focus:ring-orange-600/30';

    return (
        <main className="flex min-h-screen items-center justify-center bg-slate-100 px-4 py-10">
            <Head title="Choose your password" />
            <div className="w-full max-w-md rounded-xl bg-white p-8">
                {company?.logo_url && <img src={company.logo_url} alt="" className="mb-4 h-14 w-14 rounded-lg object-cover" />}
                {!valid ? (
                    <>
                        <h1 className="text-2xl font-semibold text-slate-900">This link no longer works</h1>
                        <p className="mt-3 text-base text-slate-700">It has been used already or is too old. Ask the person who sent it for a new one.</p>
                        <a href="/login" className="mt-6 inline-block text-base font-semibold text-orange-700 underline">Go to sign in</a>
                    </>
                ) : (
                    <form onSubmit={(e) => { e.preventDefault(); post(`/welcome/${token}`); }}>
                        <h1 className="text-2xl font-semibold text-slate-900">Welcome to {name}, {person.name}</h1>
                        <p className="mt-2 text-base text-slate-700">You will sign in as <strong className="break-all">{person.username}</strong>. Choose a password only you know.</p>
                        <label className="mt-6 block text-base font-medium text-slate-900">Password
                            <input type="password" autoFocus autoComplete="new-password" required value={data.password} onChange={(e) => setData('password', e.target.value)} className={field} />
                        </label>
                        {errors.password && <p role="alert" className="mt-1 text-sm text-red-700">{errors.password}</p>}
                        <label className="mt-4 block text-base font-medium text-slate-900">Type it again
                            <input type="password" autoComplete="new-password" required value={data.password_confirmation} onChange={(e) => setData('password_confirmation', e.target.value)} className={field} />
                        </label>
                        <button type="submit" disabled={processing} className="mt-6 w-full rounded-lg bg-orange-700 px-4 py-3 text-base font-medium text-white hover:bg-orange-800 disabled:opacity-60">Save and start</button>
                    </form>
                )}
            </div>
        </main>
    );
}
