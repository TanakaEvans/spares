import { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import axios from 'axios';
import ModuleLayout from '@/Layouts/ModuleLayout';
import ConfirmDialog from '@/Components/ConfirmDialog';
import { Field } from '@/Components/MoneyPages';
import { Card, crumbs, input, navConfig, primary, quiet } from '@/Components/MyBusiness';
import Select from '@/Components/Select';

const keep = { preserveScroll: true };

/** One group of rules with its own Save. */
function Rules({ title, words, settings, children, extra }) {
    const form = useForm(Object.fromEntries(settings.map((s) => [s.key, s.value ?? ''])));
    const { data, setData, errors } = form;
    form.transform((values) => ({ values }));
    if (settings.length === 0) return null;
    return (
        <Card title={title}>
            {words && <p className="mb-4 text-base text-slate-700">{words}</p>}
            <form onSubmit={(e) => { e.preventDefault(); form.put(route('admin.password-policy.update'), keep); }} className="space-y-4">
                {settings.map((s) => (
                    <Field key={s.key} label={s.label} hint={[s.help, s.limit].filter(Boolean).join(' ')} error={errors[`values.${s.key}`]}>
                        {s.type === 'bool' ? <span className="flex min-h-11 items-center gap-3 text-base"><input type="checkbox" checked={!!data[s.key]} onChange={(e) => setData(s.key, e.target.checked)} className="h-5 w-5" />{data[s.key] ? 'Yes' : 'No'}</span>
                            : s.type === 'select' ? <Select value={data[s.key]} onChange={(e) => setData(s.key, e.target.value)} className={input}>{Object.entries(s.options).map(([k, n]) => <option key={k} value={k}>{n}</option>)}</Select>
                                : s.type === 'text' ? <textarea rows={3} value={data[s.key]} onChange={(e) => setData(s.key, e.target.value)} className={`${input} py-2`} />
                                    : <input type="number" min="0" value={data[s.key]} onChange={(e) => setData(s.key, e.target.value)} className={`${input} max-w-40`} />}
                    </Field>
                ))}
                {children}
                <div className="flex flex-wrap items-center gap-3"><button type="submit" disabled={form.processing || !form.isDirty} className={primary}>Save</button>{extra?.(data)}</div>
            </form>
        </Card>
    );
}

const GONE = { audit: 'lines of who changed what', sends: 'messages sent', customers: 'customers lose their phone, email and address' };

function WouldGo({ data }) {
    const [said, setSaid] = useState(null);
    const years = Object.fromEntries(Object.keys(GONE).map((k) => [k, data[`keep.${k}_years`] || 0]));
    const ask = () => axios.post(route('admin.password-policy.would-go'), { years }).then((r) => setSaid(Object.entries(r.data).filter(([, n]) => n > 0).map(([k, n]) => `${n} ${GONE[k]}`).join(', ') || 'Nothing would go now.')).catch(() => setSaid('Type whole years.'));
    return <><button type="button" onClick={ask} className={quiet}>How much would go?</button>{said && <span role="status" className="text-base text-slate-900">{said}</span>}</>;
}

function WorkAccount({ now, back }) {
    const form = useForm({ name: now?.name ?? 'Microsoft', issuer: now?.issuer ?? '', client_id: now?.client_id ?? '', client_secret: '', only: now?.only ?? false });
    const { data, setData, errors } = form;
    const [stop, setStop] = useState(false);
    return (
        <Card title="Work account">
            <p className="mb-4 text-base text-slate-700">People sign in with the account they already have at work. They must be in the list of people here, with the same email address. Whoever looks after those accounts gives you what to fill in, and needs this address: <code className="break-all">{back}</code></p>
            <form onSubmit={(e) => { e.preventDefault(); form.put(route('admin.password-policy.work-account'), { ...keep, onSuccess: () => setData('client_secret', '') }); }} className="space-y-4">
                <Field label="Name on the button" error={errors.name}><input value={data.name} maxLength={40} onChange={(e) => setData('name', e.target.value)} className={input} /></Field>
                <Field label="Address of the service (issuer)" hint="Microsoft: https://login.microsoftonline.com/number of your organisation/v2.0. Google: https://accounts.google.com" error={errors.issuer}><input value={data.issuer} placeholder="https://" onChange={(e) => setData('issuer', e.target.value)} className={input} /></Field>
                <Field label="Client ID" error={errors.client_id}><input value={data.client_id} onChange={(e) => setData('client_id', e.target.value)} className={input} /></Field>
                <Field label="Client secret" hint={now ? 'Empty = as it is.' : undefined} error={errors.client_secret}><input type="password" autoComplete="new-password" value={data.client_secret} onChange={(e) => setData('client_secret', e.target.value)} className={input} /></Field>
                <label className="flex items-center gap-3 text-base text-slate-900"><input type="checkbox" checked={data.only} onChange={(e) => setData('only', e.target.checked)} className="h-5 w-5" />Only with the work account. The owner can always use a password too.</label>
                <div className="flex flex-wrap gap-3"><button type="submit" disabled={form.processing} className={primary}>Save</button>{now && <button type="button" onClick={() => setStop(true)} className={quiet}>Stop using it</button>}</div>
            </form>
            <ConfirmDialog open={stop} onCancel={() => setStop(false)} title={`Stop signing in with ${now?.name}?`} confirmLabel="Stop it" message="Everybody signs in with a password. Whoever has none needs a new login link from People." onConfirm={() => router.delete(route('admin.password-policy.work-account.destroy'), { ...keep, onFinish: () => setStop(false) })} />
        </Card>
    );
}

export default function PasswordPolicy({ settings, signIn, keep: kept, myAddress, withoutPhone, workAccount }) {
    return (
        <ModuleLayout navConfig={navConfig} title="Sign-in and safety" breadcrumbs={crumbs({ label: 'Sign-in and safety' })}>
            <Head title="Sign-in and safety" />
            <div className="max-w-3xl space-y-5">
                <Rules title="Signing in" settings={signIn}>
                    <p className="text-base text-slate-700">You are at address {myAddress} now.</p>
                    {withoutPhone.length > 0 && <p className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-base text-slate-900">Still without a phone: {withoutPhone.join(', ')}. They are asked to connect it before they can go on.</p>}
                </Rules>
                <Rules title="Passwords" settings={settings} />
                {workAccount && <WorkAccount {...workAccount} />}
                <Rules title="How long we keep things" words="What is older goes away in the night and cannot come back. Invoices, the books and stock movements always stay." settings={kept} extra={(data) => <WouldGo data={data} />} />
            </div>
        </ModuleLayout>
    );
}
