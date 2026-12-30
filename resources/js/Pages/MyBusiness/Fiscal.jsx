import { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, CircleDashed, Printer, RefreshCw, XCircle } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import { Card, crumbs, input, navConfig, primary, quiet } from '@/Components/MyBusiness';
import FormField from '@/Components/FormField';
import FindRows from '@/Components/FindRows';
import { useCan } from '@/lib/can';
import { place, today } from '@/lib/local';

const when = (d) => new Date(d).toLocaleString(place(), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
const day = (d) => new Date(`${d}T00:00:00`).toLocaleDateString(place(), { day: 'numeric', month: 'long', year: 'numeric' });
const DOT = { ok: 'bg-green-600', warn: 'bg-amber-500', fail: 'bg-red-600', connecting: 'bg-blue-600' };
const SAY = { ok: 'connected', warn: 'look at it', fail: 'needs attention', connecting: 'not started yet' };

function Step({ no, title, now, done, children }) {
    return (
        <li className={`rounded-xl border bg-white p-5 ${now ? 'border-orange-400 ring-1 ring-orange-200' : 'border-slate-200'}`} aria-current={now ? 'step' : undefined}>
            <h2 className="flex items-center gap-3 text-lg font-semibold text-slate-900">
                {done ? <CheckCircle2 className="h-6 w-6 shrink-0 text-green-700" aria-label="Done" /> : <CircleDashed className={`h-6 w-6 shrink-0 ${now ? 'text-orange-700' : 'text-slate-500'}`} aria-hidden="true" />}
                <span><span className="font-normal text-slate-700">Step {no}: </span>{title}</span>
            </h2>
            {children && <div className="mt-4 pl-9">{children}</div>}
        </li>
    );
}

function Letter({ letter, serial, office, branch }) {
    const [copied, setCopied] = useState(false);
    const text = [`To: ${office}`, '', 'Registration of a fiscal device', '', `We ask you to register a virtual fiscal device for our branch ${branch.name} and to send us its Device ID and Activation Key.`, '',
        `Taxpayer: ${letter.name ?? ''}`, `TIN: ${letter.tin ?? ''}`, letter.vat ? `VAT number: ${letter.vat}` : null, `Branch: ${branch.name}${letter.address ? `, ${letter.address}` : ''}`,
        `Product: ${letter.product ?? ''}, version ${letter.version ?? ''}`, `Device serial number: ${serial}`, '', 'Kind regards,'].filter((l) => l !== null).join('\n');
    return (
        <details className="rounded-lg border border-slate-300 bg-slate-50 p-4">
            <summary className="cursor-pointer text-base font-medium text-slate-900">I do not have them yet: show the letter to {office}</summary>
            <pre className="mt-3 whitespace-pre-wrap font-sans text-base text-slate-900">{text}</pre>
            <button type="button" className={`${quiet} mt-3`} onClick={() => navigator.clipboard?.writeText(text).then(() => setCopied(true))}>{copied ? 'Copied' : 'Copy the letter'}</button>
        </details>
    );
}

function Connect({ branch, office, letter, serial, device }) {
    const [data, setData] = useState({ branch_id: branch.id, device_no: device?.no ?? '', activation_key: '' });
    const [who, setWho] = useState(null);
    const [error, setError] = useState(null);
    const [busy, setBusy] = useState(false);
    const set = (k, v) => { setData((d) => ({ ...d, [k]: v })); setWho(null); setError(null); };
    async function ask(e) {
        e.preventDefault(); setBusy(true); setError(null);
        try { setWho((await window.axios.post(route('my-business.fiscal.who'), data)).data); } catch (x) {
            const errors = x.response?.data?.errors;
            setError(errors ? Object.values(errors)[0][0] : x.response?.data?.message ?? 'That did not work. Try again.');
        }
        setBusy(false);
    }
    return (
        <>
            <Step no={1} title={`Get two numbers from ${office}`} done={!!who} now={!who}>
                <p className="mb-3 text-base text-slate-800">You need a <strong>Device ID</strong> and an <strong>Activation Key</strong> for {branch.name}. Every branch has its own.</p>
                <Letter letter={letter} serial={serial} office={office} branch={branch} />
            </Step>
            <Step no={2} title="Type them here" done={!!who} now={!who}>
                <form onSubmit={ask} className="flex flex-wrap items-end gap-4">
                    <FormField label="Device ID" htmlFor="f-id"><input id="f-id" inputMode="numeric" required value={data.device_no} onChange={(e) => set('device_no', e.target.value.trim())} className={input} /></FormField>
                    <FormField label="Activation Key" htmlFor="f-key"><input id="f-key" required maxLength={8} autoComplete="off" value={data.activation_key} onChange={(e) => set('activation_key', e.target.value.trim().toUpperCase())} className={`${input} uppercase tracking-widest`} /></FormField>
                    <button disabled={busy || !data.device_no || data.activation_key.length !== 8} title={data.activation_key.length !== 8 ? 'The key has 8 characters' : undefined} className={who ? quiet : primary}>{busy ? `Asking ${office}…` : 'Go on'}</button>
                </form>
                {error && <p role="alert" className="mt-3 text-base font-medium text-red-700">{error}</p>}
            </Step>
            <Step no={3} title="Is this you?" now={!!who}>
                {who && (
                    <>
                        <dl className="grid gap-x-6 gap-y-2 text-base sm:grid-cols-[10rem_1fr]">
                            {[['Name', who.name], ['TIN', who.tin], ['VAT number', who.vat ?? 'Not registered'], ['Branch', who.branch], ['Address', who.address]].map(([k, v]) => <div key={k} className="contents"><dt className="text-slate-700">{k}</dt><dd className="font-semibold text-slate-900">{v}</dd></div>)}
                        </dl>
                        <p className="mt-4 text-base text-slate-700">The key works only once, so look twice.</p>
                        <button type="button" disabled={busy} className={`${primary} mt-3`} onClick={() => { setBusy(true); router.post(route('my-business.fiscal.connect'), data, { onFinish: () => setBusy(false) }); }}>{busy ? 'Connecting…' : 'Yes, this is us'}</button>
                    </>
                )}
            </Step>
        </>
    );
}

function Checks({ checks }) {
    const { can } = useCan();
    return (
        <ul className="divide-y divide-slate-200">
            {checks.map((c) => (
                <li key={c.label} className="flex flex-wrap items-center gap-x-3 gap-y-1 py-3 text-base">
                    {c.ok ? <CheckCircle2 className="h-5 w-5 shrink-0 text-green-700" aria-label="Right" /> : c.must ? <XCircle className="h-5 w-5 shrink-0 text-red-700" aria-label="Must be put right" /> : <AlertTriangle className="h-5 w-5 shrink-0 text-amber-700" aria-label="Look at this" />}
                    <span className="min-w-0 flex-1"><strong className="font-semibold text-slate-900">{c.label}</strong>{c.words && <span className="block text-slate-800">{c.words}</span>}</span>
                    {c.route && can(c.route) && <Link href={route(c.route, c.params)} className="font-medium text-orange-800 underline">{c.action}</Link>}
                </li>
            ))}
        </ul>
    );
}

export default function Fiscal({ office, live, branch, branches, serial, letter, device, checks, days, messages }) {
    const { can } = useCan();
    const [start, setStart] = useState(device?.starts_on ?? today());
    const [again, setAgain] = useState(false);
    const [busy, setBusy] = useState(false);
    const post = (name, data = {}) => router.post(route(name), { branch_id: branch.id, ...data }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const connecting = !device || device.again || again;
    const wrong = checks.some((c) => c.must && !c.ok);

    return (
        <ModuleLayout navConfig={navConfig} title={`Fiscal receipts and ${office}`} breadcrumbs={crumbs({ label: 'Tax', href: route('my-business.tax') }, { label: 'Fiscal receipts' })}>
            <Head title="Fiscal receipts" />
            <div className="max-w-4xl space-y-5">
                {branches.length > 1 && (
                    <nav aria-label="Branches" className="flex flex-wrap gap-2">
                        {branches.map((b) => (
                            <Link key={b.id} href={route('my-business.fiscal', { branch: b.id })} aria-current={b.id === branch.id ? 'page' : undefined} className={`${quiet} aria-[current=page]:border-orange-600 aria-[current=page]:bg-orange-50`}>
                                <span className={`h-3 w-3 rounded-full ${DOT[b.state] ?? 'border-2 border-slate-500'}`} />{b.name}<span className="font-normal text-slate-700">{SAY[b.state] ?? 'not connected'}</span>
                            </Link>
                        ))}
                    </nav>
                )}
                {!live && <p className="rounded-xl border border-amber-300 bg-amber-50 p-4 text-base text-slate-900"><strong>This is a test.</strong> Receipts go to the test of {office}, not to {office} itself. Go on using your fiscal device. We switch your shop to live after {office} has approved it.</p>}

                {connecting ? (
                    <ol className="space-y-4">
                        {device?.again && <li className="rounded-xl border border-blue-300 bg-blue-50 p-4 text-base text-slate-900">Your shop may now go live. Connect {branch.name} with the live numbers from {office}. The receipts of the test are then removed, and numbers begin at 1.</li>}
                        <Connect key={branch.id} branch={branch} office={office} letter={letter} serial={serial} device={device} />
                        <Step no={4} title="Ready to sell?" />
                        <Step no={5} title="Choose the first day" />
                    </ol>
                ) : !device.counts ? (
                    <ol className="space-y-4">
                        <Step no={3} title={`Connected as ${device.name ?? `device ${device.no}`}`} done />
                        <Step no={4} title="Ready to sell?" done={!wrong} now={wrong}>
                            <Checks checks={checks} />
                            {wrong && <button type="button" disabled={busy} onClick={() => post('my-business.fiscal.retry')} className={`${quiet} mt-3`}><RefreshCw className="h-5 w-5" />Try again</button>}
                        </Step>
                        <Step no={5} title="Choose the first day" now={!wrong}>
                            <p className="mb-3 text-base text-slate-800">Print a sample and look at it. From the first day, every sale and return of {branch.name} is a fiscal receipt.</p>
                            <div className="flex flex-wrap items-end gap-3">
                                <a href={route('my-business.fiscal.sample', { branch_id: branch.id })} target="_blank" rel="noreferrer" className={quiet}><Printer className="h-5 w-5" />Print a sample</a>
                                <FormField label="First day" htmlFor="f-start"><input id="f-start" type="date" min={today()} value={start} onChange={(e) => setStart(e.target.value)} className={input} /></FormField>
                                <button type="button" disabled={busy || wrong || !start} title={wrong ? 'Put the red points right first' : undefined} onClick={() => post('my-business.fiscal.start', { starts_on: start })} className={primary}>{device.starts_on ? 'Change the day' : 'Start on this day'}</button>
                            </div>
                            {device.starts_on && <p className="mt-3 text-base font-medium text-green-800">It starts on {day(device.starts_on)}.</p>}
                        </Step>
                    </ol>
                ) : (
                    <>
                        <section role="status" className={`flex flex-wrap items-center justify-between gap-4 rounded-xl border p-5 ${{ ok: 'border-green-300 bg-green-50', warn: 'border-amber-300 bg-amber-50', fail: 'border-red-300 bg-red-50' }[device.status]}`}>
                            <div className="min-w-0">
                                <h2 className="text-lg font-semibold text-slate-900">{{ ok: `Connected with ${office}`, warn: 'Look at this', fail: 'Needs attention' }[device.status]}</h2>
                                <p className="mt-1 text-base text-slate-900">{device.words}</p>
                                {device.tries > 0 && device.next_try && <p className="mt-1 text-base text-slate-800">{office} did not answer. You can go on selling; we try again at {when(device.next_try)}.</p>}
                            </div>
                            <div className="flex flex-wrap gap-2">
                                {(device.waiting > 0 || device.status !== 'ok') && <button type="button" disabled={busy} onClick={() => post('my-business.fiscal.retry')} className={quiet}><RefreshCw className="h-5 w-5" />{busy ? 'Trying…' : 'Try again now'}</button>}
                                {device.status === 'fail' && can('help.ask') && <Link href={route('help.ask')} className={quiet}>Ask us for help</Link>}
                            </div>
                        </section>
                        <Card title="Fiscal days">
                            {days.length === 0 ? <p className="text-base text-slate-800">The first sale opens the first day.</p> : (
                                <div className="overflow-x-auto"><FindRows><table className="w-full text-left text-base">
                                    <thead><tr><th className="px-2 py-2">Day</th><th className="px-2 py-2">Opened</th><th className="px-2 py-2">Closed</th><th className="px-2 py-2 text-right">Receipts</th><th className="px-2 py-2">At {office}</th><th className="px-2 py-2">Report</th></tr></thead>
                                    <tbody>{days.map((d) => (
                                        <tr key={d.id} className="border-t border-slate-200 align-top">
                                            <td className="px-2 py-2 font-semibold">{d.no}</td><td className="px-2 py-2">{when(d.opened)}</td><td className="px-2 py-2">{d.closed ? when(d.closed) : 'Open'}</td><td className="px-2 py-2 text-right tabular-nums">{d.receipts}</td>
                                            <td className="px-2 py-2">{d.problem ? <span className="font-medium text-red-800">{d.problem}</span> : d.accepted ? 'Accepted' : d.waiting ? `${d.waiting} to send` : d.closed ? 'Waiting for the answer' : 'All sent'}</td>
                                            <td className="px-2 py-2">{can('reports.fiscal-day.print') && <a href={route('reports.fiscal-day.print', d.id)} target="_blank" rel="noreferrer" className="font-medium text-orange-800 underline">{d.closed ? 'Z report' : 'So far (X)'}</a>}</td>
                                        </tr>))}</tbody>
                                </table></FindRows></div>
                            )}
                            {can('reports.cashup') && <p className="mt-3 text-base text-slate-800">You close the day on <Link href={route('reports.cashup')} className="font-medium text-orange-800 underline">Cash-up</Link>.</p>}
                        </Card>
                    </>
                )}

                {device && !connecting && (
                    <Card title="This connection">
                        <dl className="grid gap-x-6 gap-y-2 text-base sm:grid-cols-[14rem_1fr]">
                            {[['Device ID', device.no], ['Device serial number', device.serial], ['Fiscal receipts since', device.starts_on ? day(device.starts_on) : 'Not started'], ['Certificate until', device.certificate_until ? `${day(device.certificate_until)}. It renews by itself.` : 'Not known yet']].map(([k, v]) => <div key={k} className="contents"><dt className="text-slate-700">{k}</dt><dd className="font-semibold text-slate-900">{v}</dd></div>)}
                        </dl>
                        {messages.length > 0 && <details className="mt-4"><summary className="cursor-pointer text-base font-medium text-slate-900">What went wrong lately</summary><FindRows><ul className="mt-2 space-y-1 text-base text-slate-800">{messages.map((m) => <li key={m.id}>{when(m.created_at.replace(' ', 'T'))}: {m.said}</li>)}</ul></FindRows></details>}
                        {device.status === 'fail' && <button type="button" onClick={() => setAgain(true)} className={`${quiet} mt-4`}>Connect this branch again</button>}
                    </Card>
                )}
            </div>
        </ModuleLayout>
    );
}
