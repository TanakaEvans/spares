import { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import axios from 'axios';
import { ArrowDownToLine, ArrowUpFromLine, Check, Copy, FileClock, FlaskConical, KeyRound, Plus, Send } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import ConfirmDialog from '@/Components/ConfirmDialog';
import EmptyState from '@/Components/EmptyState';
import MoreFields from '@/Components/MoreFields';
import Pagination from '@/Components/Pagination';
import RecordDialog from '@/Components/RecordDialog';
import { Field, Pills } from '@/Components/MoneyPages';
import { card, crumbs, input, navConfig, primary, quiet } from '@/Components/MyBusiness';
import Select from '@/Components/Select';
import FindRows from '@/Components/FindRows';
import { useCan } from '@/lib/can';
import { place, today } from '@/lib/local';

const when = (at) => (at ? new Date(at).toLocaleString(place(), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : null);
const keep = { preserveScroll: true };
const to = (name, ...rest) => route(`my-business.connections.${name}`, ...rest);
const small = 'text-sm text-slate-700';

function Ticks({ items, value, onChange, error }) {
    return (
        <fieldset className="space-y-1">
            <div className="grid gap-x-4 sm:grid-cols-2">{Object.entries(items).map(([k, name]) => (
                <label key={k} className="flex min-h-11 items-center gap-3 text-base text-slate-900"><input type="checkbox" checked={value.includes(k)} onChange={(e) => onChange(e.target.checked ? [...value, k] : value.filter((v) => v !== k))} className="h-5 w-5" />{name}</label>
            ))}</div>
            {error && <p role="alert" className="text-base text-red-700">{error}</p>}
        </fieldset>
    );
}

/** A key or secret, shown this one time. */
function Fresh({ title, text }) {
    const [copied, setCopied] = useState(false);
    return (
        <section className="rounded-xl border-2 border-green-700 bg-green-50 p-5" role="status">
            <h2 className="text-lg font-semibold text-slate-900">{title}</h2>
            <p className="text-base text-slate-900">Copy it now and give it to whoever makes the other program. You cannot see it again.</p>
            <div className="mt-3 flex flex-wrap items-center gap-3">
                <code className="min-w-0 break-all rounded-lg border border-slate-300 bg-white px-3 py-2 text-base">{text}</code>
                <button type="button" className={quiet} onClick={() => navigator.clipboard?.writeText(text).then(() => setCopied(true))}>{copied ? <Check className="h-4 w-4" /> : <Copy className="h-4 w-4" />}{copied ? 'Copied' : 'Copy'}</button>
            </div>
        </section>
    );
}

function CompanyPick({ companies, form }) {
    if (companies.length < 2) return null;
    return <Field label="Company" error={form.errors.company_id}><Select value={form.data.company_id ?? ''} onChange={(e) => form.setData('company_id', e.target.value || null)} className={input}><option value="">All companies</option>{companies.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</Select></Field>;
}

function AddKey({ scopes, branches, companies, onClose }) {
    const form = useForm({ name: '', scopes: [], company_id: null, branch_ids: [], per_minute: 120, last_day: '' });
    const { data, setData, errors } = form;
    return (
        <RecordDialog open onClose={onClose} size="lg" title="Make a key" description="One key for each program. It works in your name, so it can never do more than you can." submitLabel="Make the key" dirty={form.isDirty} processing={form.processing} submitDisabled={!data.name || data.scopes.length === 0}
            onSubmit={() => form.post(to('keys.store'), { ...keep, onSuccess: onClose })}>
            <Field label="Which program?" error={errors.name}><input autoFocus value={data.name} maxLength={80} placeholder="Webshop" onChange={(e) => setData('name', e.target.value)} className={input} /></Field>
            <p className="text-base font-semibold text-slate-900">What may it do?</p>
            <Ticks items={scopes} value={data.scopes} onChange={(v) => setData('scopes', v)} error={errors.scopes} />
            <CompanyPick companies={companies} form={form} />
            <MoreFields>
                <div className="space-y-4">
                    {branches.length > 1 && <div><p className="text-base font-semibold text-slate-900">Only these branches</p><p className={small}>Tick none for all of them.</p><Ticks items={Object.fromEntries(branches.map((b) => [b.id, b.name]))} value={data.branch_ids.map(String)} onChange={(v) => setData('branch_ids', v.map(Number))} error={errors.branch_ids} /></div>}
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Stops after" hint="Empty = until you stop it." error={errors.last_day}><input type="date" min={today()} value={data.last_day} onChange={(e) => setData('last_day', e.target.value)} className={input} /></Field>
                        <Field label="Most calls in a minute" error={errors.per_minute}><input type="number" min="1" max="1000" value={data.per_minute} onChange={(e) => setData('per_minute', e.target.value)} className={input} /></Field>
                    </div>
                </div>
            </MoreFields>
        </RecordDialog>
    );
}

function AddHook({ events, companies, onClose }) {
    const form = useForm({ name: '', url: '', events: [], company_id: null });
    const { data, setData, errors } = form;
    return (
        <RecordDialog open onClose={onClose} size="lg" title="Add an address" description="We send a short message to this address when something happens here." dirty={form.isDirty} processing={form.processing} submitDisabled={!data.name || !data.url || data.events.length === 0}
            onSubmit={() => form.post(to('messages.store'), { ...keep, onSuccess: onClose })}>
            <Field label="Which program?" error={errors.name}><input autoFocus value={data.name} maxLength={80} placeholder="Webshop" onChange={(e) => setData('name', e.target.value)} className={input} /></Field>
            <Field label="Address" hint="You get it from whoever makes the other program." error={errors.url}><input value={data.url} maxLength={500} placeholder="https://" onChange={(e) => setData('url', e.target.value)} className={input} /></Field>
            <p className="text-base font-semibold text-slate-900">Tell it when</p>
            <Ticks items={events} value={data.events} onChange={(v) => setData('events', v)} error={errors.events} />
            <CompanyPick companies={companies} form={form} />
        </RecordDialog>
    );
}

function AddFile({ whats, branches, folder, onClose }) {
    const form = useForm({ name: '', direction: 'out', what: Object.keys(whats.out)[0] ?? '', place: 'sftp', host: '', port: 22, username: '', password: '', host_key: '', path: '', every: 'day', at: '05:00', branch_id: null });
    const { data, setData, errors } = form;
    const [looking, setLooking] = useState(false);
    const [wrong, setWrong] = useState(null);
    const sftp = data.place === 'sftp';
    const look = () => {
        setLooking(true); setWrong(null);
        axios.post(to('files.look'), { host: data.host, port: data.port }).then((r) => setData('host_key', r.data.key)).catch((e) => setWrong(e.response?.data?.message ?? 'No answer.')).finally(() => setLooking(false));
    };
    return (
        <RecordDialog open onClose={onClose} size="lg" title="Add a file" dirty={form.isDirty} processing={form.processing} submitDisabled={!data.name || !data.what || !data.path || (sftp && (!data.host_key || !data.username || !data.password))}
            onSubmit={() => form.post(to('files.store'), { ...keep, onSuccess: onClose })}>
            <Pills label="Direction" value={data.direction} onPick={(direction) => setData({ ...data, direction, what: Object.keys(whats[direction])[0] ?? '' })} items={[['out', 'We send a file'], ['in', 'We fetch files']]} />
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Name" error={errors.name}><input value={data.name} maxLength={80} placeholder="Stock for the webshop" onChange={(e) => setData('name', e.target.value)} className={input} /></Field>
                <Field label="What is in it?" error={errors.what}><Select value={data.what} onChange={(e) => setData('what', e.target.value)} className={input}>{Object.entries(whats[data.direction]).map(([k, n]) => <option key={k} value={k}>{n}</option>)}</Select></Field>
                <Field label="How often?" error={errors.every}><Select value={data.every} onChange={(e) => setData('every', e.target.value)} className={input}><option value="day">Every day</option><option value="hour">Every hour</option></Select></Field>
                {data.every === 'day' && <Field label="At" error={errors.at}><input type="time" value={data.at} onChange={(e) => setData('at', e.target.value)} className={input} /></Field>}
                {branches.length > 1 && <Field label="Branch" error={errors.branch_id}><Select value={data.branch_id ?? ''} onChange={(e) => setData('branch_id', e.target.value || null)} className={input}><option value="">{data.direction === 'in' ? 'My own branch' : 'All my branches'}</option>{branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</Select></Field>}
            </div>
            {data.direction === 'in' && <p className="text-base text-slate-700">The first line of the file holds the names of the columns, as in the example under <Link href={route('imports.index')} className="font-medium text-orange-800 underline">Load from Excel</Link>.</p>}
            {folder && <Pills label="Where" value={data.place} onPick={(p) => setData('place', p)} items={[['sftp', 'Another server (SFTP)'], ['folder', 'The shared folder here']]} />}
            <div className="grid gap-4 sm:grid-cols-2">
                {sftp && <Field label="Server" error={errors.host}><input value={data.host} placeholder="files.example.com" onChange={(e) => setData({ ...data, host: e.target.value.trim(), host_key: '' })} className={input} /></Field>}
                {sftp && <Field label="Port" error={errors.port}><input type="number" value={data.port} onChange={(e) => setData({ ...data, port: e.target.value, host_key: '' })} className={input} /></Field>}
                {sftp && <Field label="Username" error={errors.username}><input autoComplete="off" value={data.username} onChange={(e) => setData('username', e.target.value)} className={input} /></Field>}
                {sftp && <Field label="Password" error={errors.password}><input type="password" autoComplete="new-password" value={data.password} onChange={(e) => setData('password', e.target.value)} className={input} /></Field>}
                <Field label="Folder" error={errors.path}><input value={data.path} placeholder="/upload" onChange={(e) => setData('path', e.target.value)} className={input} /></Field>
            </div>
            {sftp && (data.host_key
                ? <p className="rounded-lg border border-slate-300 bg-slate-50 p-3 text-base text-slate-900">The server shows this key: <code className="break-all">SHA256:{data.host_key}</code>. Ask its owner whether that is right. We never talk to a server with another key.</p>
                : <button type="button" disabled={!data.host || looking} onClick={look} className={quiet}><KeyRound className="h-4 w-4" />{looking ? 'Looking…' : 'Look at the server'}</button>)}
            {(wrong || errors.host_key) && <p role="alert" className="text-base text-red-700">{wrong ?? errors.host_key}</p>}
        </RecordDialog>
    );
}

function Keys({ keys, scopeNames, address, may, onAdd }) {
    const [stop, setStop] = useState(null);
    if (keys.length === 0) return <EmptyState icon={KeyRound} title="No keys yet" message="A webshop or accounting program needs a key before it can work together with SparesPro." action={may && <button type="button" onClick={onAdd} className={primary}><Plus className="h-5 w-5" />Make a key</button>} />;
    return (
        <>
            <p className={small}>The address for the other program: <code className="break-all">{address}</code></p>
            <FindRows><ul className="space-y-3">{keys.map((k) => (
                <li key={k.id} className={`${card} flex flex-wrap items-start justify-between gap-3`}>
                    <div className="min-w-0 flex-1 basis-72">
                        <p className="text-base font-semibold text-slate-900">{k.name} <span className="font-normal text-slate-700">{k.starts_with}…</span>{!k.works && <span className="font-normal text-red-700"> · {k.stopped ? 'stopped' : 'does not work any more'}</span>}</p>
                        <p className="text-base text-slate-900">{k.scopes.map((s) => scopeNames[s]).join(', ')}</p>
                        <p className={small}>{[k.for, k.branches.join(', '), `in the name of ${k.by}`, k.last_day && `until ${new Date(`${k.last_day}T00:00:00`).toLocaleDateString(place())}`].filter(Boolean).join(' · ')}</p>
                        <p className={small}>{k.last_used ? `Used last ${when(k.last_used)} · ${k.calls} calls in 30 days${k.refused ? `, ${k.refused} refused` : ''}` : 'Not used yet'}</p>
                    </div>
                    {may && !k.stopped && <button type="button" onClick={() => setStop(k)} className={quiet}>Stop</button>}
                </li>
            ))}</ul></FindRows>
            <ConfirmDialog open={!!stop} onCancel={() => setStop(null)} title={`Stop the key of ${stop?.name}?`} confirmLabel="Stop it" message="The program cannot do anything here from now on. This cannot be undone; you can make a new key." onConfirm={() => router.post(to('keys.stop', stop.id), {}, { ...keep, onFinish: () => setStop(null) })} />
        </>
    );
}

const STATE = { sent: 'arrived', waiting: 'waits', given_up: 'given up' };

function Hooks({ hooks, deliveries, events, state, may, onAdd }) {
    const name = (e) => events[e] ?? 'Test';
    if (hooks.length === 0) return <EmptyState icon={Send} title="No addresses yet" message="Another program can hear at once when an invoice is made or stock changes." action={may && <button type="button" onClick={onAdd} className={primary}><Plus className="h-5 w-5" />Add an address</button>} />;
    return (
        <>
            <FindRows><ul className="space-y-3">{hooks.map((h) => (
                <li key={h.id} className={`${card} flex flex-wrap items-start justify-between gap-3`}>
                    <div className="min-w-0 flex-1 basis-72">
                        <p className="text-base font-semibold text-slate-900">{h.name}{!h.is_active && <span className="font-normal text-slate-700"> · off</span>}</p>
                        <p className="break-all text-base text-slate-900">{h.url}</p>
                        <p className={small}>{h.events.map(name).join(' · ')}</p>
                        {(h.waiting > 0 || h.given_up > 0) && <p className={small}>{[h.waiting > 0 && `${h.waiting} waiting`, h.given_up > 0 && `${h.given_up} given up`].filter(Boolean).join(', ')}</p>}
                    </div>
                    {may && <div className="flex flex-wrap gap-2">
                        {h.is_active && <button type="button" onClick={() => router.post(to('messages.test', h.id), {}, keep)} className={quiet}>Send a test</button>}
                        <button type="button" onClick={() => router.post(to('messages.switch', h.id), {}, keep)} className={quiet}>{h.is_active ? 'Switch off' : 'Switch on'}</button>
                    </div>}
                </li>
            ))}</ul></FindRows>
            <section className={card}>
                <div className="mb-2 flex flex-wrap items-center justify-between gap-3"><h2 className="text-lg font-semibold text-slate-900">Messages</h2><Pills label="Which" value={state} onPick={(s) => router.get(to('index'), { show: 'messages', ...(s && { state: s }) }, { ...keep, preserveState: true })} items={[['', 'All'], ['failed', 'Not arrived']]} /></div>
                {deliveries.data.length === 0 ? <p className="text-base text-slate-700">Nothing here.</p> : <ul className="divide-y divide-slate-200">{deliveries.data.map((d) => (
                    <li key={d.id} className="py-3">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="min-w-0 flex-1 basis-64"><p className="text-base text-slate-900">{name(d.event)} <span className={d.status === 'given_up' ? 'text-red-700' : 'text-slate-700'}>· {STATE[d.status]}</span></p>
                                <p className={small}>{[d.to, when(d.at), d.tries > 1 && `${d.tries} tries`, d.answer_code && `answer ${d.answer_code}`, d.status === 'waiting' && d.tries > 0 && `again ${when(d.next)}`].filter(Boolean).join(' · ')}</p></div>
                            {may && d.status !== 'waiting' && <button type="button" onClick={() => router.post(to('messages.again', d.id), {}, keep)} className={quiet}>Send again</button>}
                        </div>
                        <details className="mt-1"><summary className="cursor-pointer text-sm text-slate-700">What was sent</summary><pre className="mt-2 max-h-64 overflow-auto rounded-lg bg-slate-100 p-3 text-sm text-slate-900">{JSON.stringify(JSON.parse(d.body), null, 2)}</pre>{d.answer && <p className={small}>Their answer: {d.answer}</p>}</details>
                    </li>
                ))}</ul>}
                <Pagination data={deliveries} />
            </section>
        </>
    );
}

function Files({ files, whats, may, onAdd }) {
    if (files.length === 0) return <EmptyState icon={FileClock} title="No files yet" message="Send your stock or prices to another program every night, or fetch its files." action={may && <button type="button" onClick={onAdd} className={primary}><Plus className="h-5 w-5" />Add a file</button>} />;
    return (
        <FindRows><ul className="space-y-3">{files.map((f) => (
            <li key={f.id} className={card}>
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="min-w-0 flex-1 basis-72">
                        <p className="flex items-center gap-2 text-base font-semibold text-slate-900">{f.direction === 'out' ? <ArrowUpFromLine className="h-4 w-4" /> : <ArrowDownToLine className="h-4 w-4" />}{f.name}{!f.is_active && <span className="font-normal text-slate-700"> · stopped</span>}</p>
                        <p className="text-base text-slate-900">{whats[f.direction][f.what] ?? f.what}, {f.every === 'hour' ? 'every hour' : `every day at ${f.at}`}</p>
                        <p className={small}>{[f.place === 'sftp' ? `${f.host} ${f.path}` : `Shared folder ${f.path}`, f.branch, `in the name of ${f.by}`, f.next && `next ${when(f.next)}`].filter(Boolean).join(' · ')}</p>
                    </div>
                    {may && <div className="flex flex-wrap gap-2">{f.is_active && <button type="button" onClick={() => router.post(to('files.run', f.id), {}, keep)} className={quiet}>Do it now</button>}<button type="button" onClick={() => router.post(to('files.switch', f.id), {}, keep)} className={quiet}>{f.is_active ? 'Stop' : 'Start again'}</button></div>}
                </div>
                {f.runs.length > 0 && <ul className="mt-3 space-y-1 border-t border-slate-200 pt-3">{f.runs.map((r) => <li key={r.id} className={r.status === 'failed' ? 'text-sm text-red-700' : small}>{when(r.at)} · {r.words}{r.file && ` ${r.file}`}{r.data_import_id && <> · <Link href={route('imports.result', r.data_import_id)} className="font-medium text-orange-800 underline">See the result</Link></>}</li>)}</ul>}
            </li>
        ))}</ul></FindRows>
    );
}

/** Let other programs work together with SparesPro. */
export default function Connections(props) {
    const { show, fresh } = props;
    const { can } = useCan();
    const [adding, setAdding] = useState(false);
    const may = can({ keys: 'my-business.connections.keys.store', messages: 'my-business.connections.messages.store', files: 'my-business.connections.files.store' }[show]);
    const [Add, List, words, some] = { keys: [AddKey, Keys, 'Make a key', props.keys], messages: [AddHook, Hooks, 'Add an address', props.hooks], files: [AddFile, Files, 'Add a file', props.files] }[show];
    const close = () => setAdding(false);
    return (
        <ModuleLayout navConfig={navConfig} title="Connections" breadcrumbs={crumbs({ label: 'Connections' })}
            actions={<div className="flex flex-wrap gap-2">
                {show === 'keys' && can('my-business.connections.try') && <Link href={to('try')} className={quiet}><FlaskConical className="h-4 w-4" />Try a key</Link>}
                {may && some.length > 0 && <button type="button" onClick={() => setAdding(true)} className={primary}><Plus className="h-5 w-5" />{words}</button>}
            </div>}>
            <Head title="Connections" />
            <div className="max-w-5xl space-y-5">
                <Pills label="What" value={show} onPick={(s) => router.get(to('index'), s === 'keys' ? {} : { show: s })} items={[['keys', 'Keys'], ['messages', 'Messages'], ['files', 'Files']]} />
                {fresh && <Fresh key={fresh.text} {...fresh} />}
                <List {...props} may={may} onAdd={() => setAdding(true)} />
            </div>
            {adding && <Add {...props} onClose={close} />}
        </ModuleLayout>
    );
}
