import { useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import FormField from '@/Components/FormField';
import { Card, input, navConfig, primary, quiet } from '@/Components/MyBusiness';
import { place } from '@/lib/local';

/** Changing how you sign in always asks for your password again. */
function WithPassword({ to, button, look = primary, children }) {
    const { data, setData, post, processing, errors, reset } = useForm({ password: '' });
    return (
        <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); post(route(to), { preserveScroll: true, onSuccess: () => reset(), onError: () => reset() }); }}>
            {children}
            <FormField label="Your password" error={errors.password} required><input type="password" autoComplete="current-password" required value={data.password} onChange={(e) => setData('password', e.target.value)} className={input} /></FormField>
            <button type="submit" disabled={processing} className={look}>{button}</button>
        </form>
    );
}

function Codes({ codes }) {
    return (
        <section className="rounded-xl border border-orange-200 bg-orange-50 p-5">
            <h2 className="text-lg font-semibold">Your recovery codes</h2>
            <p className="my-3 text-base">Each code lets you in once when you do not have your phone. Print them or write them down now: they are not shown again. Keep them away from the computer.</p>
            <ul className="mb-4 grid grid-cols-2 gap-x-6 gap-y-1 font-mono text-lg">{codes.map((c) => <li key={c}>{c}</li>)}</ul>
            <button type="button" onClick={() => window.print()} className={`${quiet} print:hidden`}><Printer className="h-5 w-5" /> Print</button>
        </section>
    );
}

function Connect({ qr, secret }) {
    const { data, setData, post, processing, errors } = useForm({ code: '' });
    return (
        <Card title="Connect your phone">
            <ol className="list-decimal space-y-4 pl-5 text-base text-slate-800">
                <li>Install an authenticator app on your phone, such as Google Authenticator or Microsoft Authenticator.</li>
                <li>In the app, choose to add an account and scan this picture.
                    <img src={qr} alt="Picture to scan with the authenticator app" className="my-3 h-48 w-48 border border-slate-200" />
                    <span className="block text-slate-700">Cannot scan it? Type this key: <span className="break-all font-mono">{secret}</span></span></li>
                <li>Type the six numbers the app shows.
                    <form className="mt-2 space-y-3" onSubmit={(e) => { e.preventDefault(); post(route('password.two-step.confirm'), { onError: () => setData('code', '') }); }}>
                        <FormField label="Code" error={errors.code} required><input autoFocus required inputMode="numeric" autoComplete="one-time-code" value={data.code} onChange={(e) => setData('code', e.target.value)} className={`${input} max-w-48 text-xl tracking-widest`} /></FormField>
                        <button type="submit" disabled={processing} className={primary}>Switch it on</button>
                    </form></li>
            </ol>
        </Card>
    );
}

const when = (at) => new Date(at).toLocaleString(place(), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });

function Places({ places }) {
    return (
        <Card title="Where you are signed in">
            <ul className="divide-y divide-slate-200">{places.map((p) => (
                <li key={p.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                    <span className="text-base text-slate-900">{p.device}{p.here && <strong> · here</strong>}<span className="block text-sm text-slate-700">{p.ip} · since {when(p.since)} · last used {when(p.seen)}</span></span>
                    {!p.here && <button type="button" onClick={() => router.post(route('password.places.end', p.id), {}, { preserveScroll: true })} className={quiet}>Sign out there</button>}
                </li>
            ))}</ul>
            <p className="mt-2 text-base text-slate-700">Do you see a place that is not you? Sign out there and change your password.</p>
        </Card>
    );
}

export default function TwoStep({ on, codes_left: left, secret, qr, codes, must, places = [] }) {
    const [open, setOpen] = useState(null);
    return (
        <ModuleLayout heading navConfig={navConfig} title="My sign-in" breadcrumbs={[{ label: 'My sign-in' }]}>
            <div className="max-w-2xl space-y-5">
                {codes && <Codes codes={codes} />}
                {secret ? <Connect qr={qr} secret={secret} /> : (
                    <Card title="Code from your phone">
                        {!on && <WithPassword to="password.two-step.start" button="Connect my phone">
                            <p className="text-base text-slate-700">Somebody who knows your password still cannot sign in as you, because the system also asks for six numbers from your phone. Owners and managers should use this.</p>
                        </WithPassword>}
                        {on && <>
                            <p className="mb-4 text-base text-slate-700">This is <strong>on</strong>. You have {left} recovery {left === 1 ? 'code' : 'codes'} left.{left < 3 && ' Make new ones soon.'}</p>
                            {!open && <div className="flex flex-wrap gap-2"><button type="button" onClick={() => setOpen('codes')} className={quiet}>Make new recovery codes</button>{!must && <button type="button" onClick={() => setOpen('off')} className={`${quiet} text-red-700`}>Switch it off</button>}</div>}
                            {open === 'codes' && <WithPassword to="password.two-step.codes" button="Make new codes"><p className="text-base text-slate-700">The old codes stop working.</p></WithPassword>}
                            {open === 'off' && <WithPassword to="password.two-step.off" button="Switch it off"><p className="text-base text-slate-700">After this your password alone is enough. To use a new phone, switch it off and connect again.</p></WithPassword>}
                        </>}
                    </Card>
                )}
                {places.length > 0 && <Places places={places} />}
                <Card title="Password"><Link href={route('password.change')} className={quiet}>Change my password</Link></Card>
            </div>
        </ModuleLayout>
    );
}
