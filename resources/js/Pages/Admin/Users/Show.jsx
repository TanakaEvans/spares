import { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Copy, MessageCircle, Printer } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import ConfirmDialog from '@/Components/ConfirmDialog';
import PersonFields from '@/Components/PersonFields';
import { Card, crumbs, navConfig, primary, quiet } from '@/Components/MyBusiness';
import { useCan } from '@/lib/can';

/** Shown once, straight after it was made. */
function Invite({ invite, person }) {
    const [copied, setCopied] = useState(false);
    if (invite.password) {
        return (
            <section className="rounded-xl border border-orange-200 bg-orange-50 p-5 print:border-black">
                <h2 className="text-lg font-semibold">First login for {person.name}</h2>
                <dl className="my-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-lg"><dt>Open</dt><dd className="font-mono">{invite.address}</dd><dt>Username</dt><dd className="font-mono font-bold">{invite.username}</dd><dt>Password</dt><dd className="font-mono font-bold">{invite.password}</dd></dl>
                <p className="mb-3 text-base">Print or write this down now: it is not shown again. The system asks for a new password at the first sign-in.</p>
                <button type="button" onClick={() => window.print()} className={`${quiet} print:hidden`}><Printer className="h-5 w-5" /> Print</button>
            </section>
        );
    }
    return (
        <section className="rounded-xl border border-orange-200 bg-orange-50 p-5">
            <h2 className="text-lg font-semibold">Send this link to {person.name}</h2>
            <p className="my-3 break-all rounded-lg bg-white p-3 font-mono text-base">{invite.link}</p>
            <p className="mb-3 text-base">It works once, for two days. Whoever has it can sign in as {person.name}, so send it only to them.</p>
            <div className="flex flex-wrap gap-2">
                <a href={`https://wa.me/?text=${encodeURIComponent(`Choose your password here: ${invite.link}`)}`} target="_blank" rel="noreferrer" className={primary}><MessageCircle className="h-5 w-5" /> Send by WhatsApp</a>
                <button type="button" onClick={() => navigator.clipboard?.writeText(invite.link).then(() => setCopied(true))} className={quiet}><Copy className="h-5 w-5" /> {copied ? 'Copied' : 'Copy'}</button>
            </div>
        </section>
    );
}

export default function PersonShow({ person, roles, branches, may_change: mayChange, can: abilities, did, invite }) {
    const { can } = useCan();
    const known = roles.some((r) => r.id === person.role_id) ? roles : [...roles, { id: person.role_id, name: person.role }].filter((r) => r.id);
    const form = useForm({ name: person.name, email: person.email ?? '', username: person.username, role_id: person.role_id ?? '', branches: person.branches, home: person.home ?? branches[0]?.id });
    const [ask, setAsk] = useState(null);
    const post = (name, data = {}) => router.post(route(name, person.id), data, { preserveScroll: true });
    const off = person.status !== 'active';
    return (
        <ModuleLayout heading navConfig={navConfig} title={person.name} breadcrumbs={crumbs({ label: 'People', href: route('auth.users.index') }, { label: person.name })}>
            <div className="max-w-3xl space-y-5">
                {invite && <Invite invite={invite} person={person} />}
                {off && <p className="rounded-xl border border-red-200 bg-red-50 p-4 text-base font-medium text-red-800">{person.name} is switched off and cannot sign in.</p>}
                {person.locked && <div className="flex flex-wrap items-center gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-base"><span className="flex-1">Too many wrong passwords. {person.name} must wait.</span>{mayChange && <button type="button" onClick={() => post('auth.users.unlock')} className={quiet}>Let them try again now</button>}</div>}

                <Card>
                    <form onSubmit={(e) => { e.preventDefault(); form.patch(route('auth.users.update', person.id), { preserveScroll: true }); }} className="space-y-5">
                        <PersonFields form={form} roles={known} branches={branches} disabled={!mayChange} />
                        {mayChange ? <button type="submit" disabled={form.processing || !form.isDirty} className={primary}>Save</button> : <p className="text-base text-slate-600">You can look, but not change this person.</p>}
                    </form>
                </Card>

                <Card title="Signing in">
                    <p className="mb-4 text-base text-slate-700">{person.last ? `Last signed in ${person.last}.` : person.ready ? 'Has not signed in yet.' : 'Has not chosen a password yet.'} Works at: {person.where}.{person.two_step && ' Signs in with a code from the phone.'}</p>
                    {mayChange && <div className="flex flex-wrap gap-2">
                        {!off && <><button type="button" onClick={() => post('auth.users.let-in', { how: 'link' })} className={quiet}>Forgot password: make a link</button>
                            {person.email && <button type="button" onClick={() => post('auth.users.let-in', { how: 'email' })} className={quiet}>Email the link</button>}
                            {!person.me && <button type="button" onClick={() => setAsk('password')} className={quiet}>Print a first password</button>}
                            <button type="button" onClick={() => setAsk('out')} className={quiet}>Sign out everywhere</button></>}
                        {!person.me && person.two_step && <button type="button" onClick={() => setAsk('phone')} className={quiet}>Phone lost</button>}
                        {!person.me && <button type="button" onClick={() => (off ? router.patch(route('auth.users.toggle-status', person.id)) : setAsk('off'))} className={`${quiet} ${off ? '' : 'text-red-700'}`}>{off ? 'Switch on again' : 'Switch off'}</button>}
                    </div>}
                </Card>

                {abilities.length > 0 && <Card title={`What ${person.name} can do`}><dl className="space-y-3 text-base">{abilities.map((g) => <div key={g.group}><dt className="font-semibold">{g.group}</dt><dd className="text-slate-700">{g.lines.join(' · ')}</dd></div>)}</dl></Card>}
                {did && <Card title="What they changed last">{did.length === 0 ? <p className="text-base text-slate-600">Nothing yet.</p> : <ul className="space-y-1 text-base">{did.map((d) => <li key={d.id}>{d.what}{d.label && `: ${d.label}`}, <span className="text-slate-600">{d.when}</span></li>)}</ul>}{can('admin.audit-log.index') && <a href={route('admin.audit-log.index')} className="mt-2 inline-block text-base font-medium text-orange-800 underline">Who changed what</a>}</Card>}
            </div>
            <ConfirmDialog open={ask === 'off'} destructive title={`Switch off ${person.name}?`} message="They are signed out now and cannot come back until you switch them on. What they did stays." confirmLabel="Switch off" onCancel={() => setAsk(null)} onConfirm={() => router.patch(route('auth.users.toggle-status', person.id), {}, { onFinish: () => setAsk(null) })} />
            <ConfirmDialog open={ask === 'out'} title="Sign out everywhere?" message="Use this for a lost or stolen phone. Every phone and computer must sign in again." confirmLabel="Sign out" onCancel={() => setAsk(null)} onConfirm={() => router.post(route('auth.users.sign-out', person.id), {}, { onFinish: () => setAsk(null) })} />
            <ConfirmDialog open={ask === 'phone'} title="Phone lost?" message={`Make sure it is really ${person.name} who asks. After this the password alone is enough, until they connect a phone again.`} confirmLabel="Password only" onCancel={() => setAsk(null)} onConfirm={() => router.post(route('auth.users.two-step-off', person.id), {}, { preserveScroll: true, onFinish: () => setAsk(null) })} />
            <ConfirmDialog open={ask === 'password'} title="Make a new first password?" message={`The old password of ${person.name} stops working now.`} confirmLabel="Make it" onCancel={() => setAsk(null)} onConfirm={() => router.post(route('auth.users.let-in', person.id), { how: 'password' }, { onFinish: () => setAsk(null) })} />
        </ModuleLayout>
    );
}
