import { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { Copy, MessageCircle, UserPlus } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/sales';
import CustomerSearch from '@/Components/CustomerSearch';
import EntityLink from '@/Components/EntityLink';
import MoneyDisplay from '@/Components/MoneyDisplay';
import StatusBadge from '@/Components/StatusBadge';
import ConfirmDialog from '@/Components/ConfirmDialog';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Card, input, primary, quiet, useErrors } from '@/Components/MyBusiness';
import { day } from '@/Components/MoneyPages';
import Select from '@/Components/Select';
import FindRows from '@/Components/FindRows';
import { place } from '@/lib/local';

const when = (at) => new Date(at).toLocaleString(place(), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
const STATE = { in: 'Uses it', invited: 'Has a link, no password yet', late: 'The link is too old', off: 'Stopped' };

export default function OnlineOrders({ waiting, answered, people, address, branches, give }) {
    const [no, setNo] = useState(null);
    const [giving, setGiving] = useState(!!give);
    const [link, setLink] = useState(null); // {link, name, whatsapp}
    const [stop, setStop] = useState(null);
    const [renew, setRenew] = useState(null);
    const [busy, setBusy] = useState(false);
    const post = (name, id, done) => router.post(route(name, id), {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); done?.(); } });

    return (
        <ModuleLayout navConfig={navConfig} title="Online orders" breadcrumbs={[{ label: 'Sell', href: '/modules/sales' }, { label: 'Online orders' }]}>
            <Head title="Online orders" />
            <div className="max-w-4xl space-y-4">
                {waiting.length === 0 && <Card><p className="text-base text-slate-900">No order waits for an answer.</p></Card>}
                {waiting.map((o) => {
                    const left = o.customer.limit - o.customer.owes;
                    const short = o.lines.filter((l) => l.free < l.qty);
                    return (
                        <section key={o.id} aria-label={`Order ${o.number}`} className="rounded-xl border border-slate-300 bg-white p-5 text-base text-slate-900">
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div><h2 className="text-lg font-semibold"><EntityLink type="customer" id={o.customer.id} label={o.customer.name} /></h2>
                                    <p><EntityLink type="order" id={o.id} label={o.number} />, {when(o.at)}{o.by && `, by ${o.by}`}{branches.length > 1 && o.branch && `, for ${o.branch}`}{o.order_number && `. Their number ${o.order_number}`}</p></div>
                                <MoneyDisplay amount={o.total} className="text-xl font-semibold" />
                            </div>
                            {o.note && <p className="mt-2">“{o.note}”</p>}
                            <ul className="mt-3 divide-y divide-slate-200 border-y border-slate-200">{o.lines.map((l) => (
                                <li key={l.id} className="flex flex-wrap items-center justify-between gap-x-6 py-2"><span className="min-w-0"><EntityLink type="part" id={l.part_id} label={l.part_number} mono className="font-semibold" /> {l.description}</span>
                                    <span className="whitespace-nowrap"><b className="font-semibold">{l.qty}</b> wanted, <span className={l.free < l.qty ? 'font-semibold text-amber-900' : ''}>{l.free} free on the shelf</span></span></li>
                            ))}</ul>
                            <p className="mt-3">{o.customer.owes < 0 ? <>We owe them <MoneyDisplay amount={-o.customer.owes} />. Their limit is</> : <>Owes <MoneyDisplay amount={o.customer.owes} /> of a limit of</>} <MoneyDisplay amount={o.customer.limit} />.{o.customer.on_hold ? <b className="font-semibold text-red-800"> This account is on hold.</b> : o.total > left && <b className="font-semibold text-amber-900"> This order goes over the limit: they pay it when they collect, or you raise the limit.</b>}</p>
                            {short.length > 0 && <p className="mt-1">Not everything is on the shelf. What is missing has to be ordered.</p>}
                            <div className="mt-4 flex flex-wrap gap-3">
                                <button type="button" disabled={busy} className={primary} onClick={() => post('sales.online-orders.accept', o.id)}>Accept</button>
                                <button type="button" disabled={busy} className={quiet} onClick={() => setNo(o)}>Say no</button>
                            </div>
                        </section>
                    );
                })}

                {answered.length > 0 && <Card title="Answered">
                    <FindRows><ul className="divide-y divide-slate-200 text-base text-slate-900">{answered.map((o) => (
                        <li key={o.id} className="flex flex-wrap items-center gap-x-6 gap-y-1 py-2.5"><span className="min-w-0 flex-1"><EntityLink type="order" id={o.id} label={o.number} /> <EntityLink type="customer" id={o.customer_id} label={o.customer} />, {day(o.date)}{o.reason && <span className="block">{o.reason}</span>}</span><StatusBadge status={o.status} label={o.status === 'confirmed' ? 'waiting for the customer' : undefined} /><MoneyDisplay amount={o.total} className="font-semibold" /></li>
                    ))}</ul></FindRows>
                </Card>}

                {people && <Card title="Who can order online">
                    <p className="text-base text-slate-900">They log in at <b className="break-all font-semibold">{address}</b>. They see only their own prices, orders and account.</p>
                    <button type="button" className={`${people.length ? quiet : primary} mt-3`} onClick={() => setGiving(true)}><UserPlus className="h-5 w-5" />Give a customer access</button>
                    <FindRows><ul className="mt-3 divide-y divide-slate-200 text-base text-slate-900">{people.map((p) => (
                        <li key={p.id} className="flex flex-wrap items-center gap-x-6 gap-y-2 py-3">
                            <span className="min-w-0 basis-full sm:basis-0 sm:flex-1"><b className="font-semibold">{p.name}</b>, <EntityLink type="customer" id={p.customer_id} label={p.customer} /><span className="block">{p.login}. {STATE[p.state]}{p.seen && `, last here ${day(p.seen)}`}{branches.length > 1 && p.branch && `. Orders go to ${p.branch}`}</span></span>
                            <button type="button" disabled={busy} className={quiet} onClick={() => setRenew(p)}>New link</button>
                            {p.state !== 'off' && <button type="button" disabled={busy} className={quiet} onClick={() => setStop(p)}>Stop</button>}
                        </li>
                    ))}</ul></FindRows>
                </Card>}
            </div>
            {no && <SayNo order={no} onClose={() => setNo(null)} />}
            {giving && <Give branches={branches} first={give} onClose={() => setGiving(false)} onLink={(l) => { setGiving(false); setLink(l); router.reload({ only: ['people'] }); }} />}
            {link && <TheLink {...link} onClose={() => setLink(null)} />}
            <ConfirmDialog open={!!stop} onCancel={() => setStop(null)} title={`Stop access for ${stop?.name}?`} message="They are logged out at once. Orders they made stay." confirmLabel="Stop access" onConfirm={() => post('sales.online-orders.people.off', stop.id, () => setStop(null))} />
            <ConfirmDialog open={!!renew} onCancel={() => setRenew(null)} title={`New link for ${renew?.name}?`} message="Their old password stops working. With the link they choose a new one." confirmLabel="Make a link" onConfirm={() => window.axios.post(route('sales.online-orders.people.link', renew.id)).then(({ data }) => { setLink(data); router.reload({ only: ['people'] }); }).finally(() => setRenew(null))} />
        </ModuleLayout>
    );
}

function SayNo({ order, onClose }) {
    const errors = useErrors();
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}><DialogContent><DialogHeader><DialogTitle>Say no to {order.number}</DialogTitle><DialogDescription>{order.customer.name} sees what you write here.</DialogDescription></DialogHeader>
            <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); router.post(route('sales.online-orders.decline', order.id), { reason }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: onClose }); }}>
                <label className="block text-base font-medium text-slate-900">Why?<input autoFocus value={reason} maxLength={200} onChange={(e) => setReason(e.target.value)} placeholder="For example: we cannot get this part any more" className={`${input} mt-1`} /></label>
                {errors.reason && <p role="alert" className="text-base text-red-800">{errors.reason}</p>}
                <div className="flex justify-end gap-3"><button type="button" onClick={onClose} className={quiet}>Back</button><button disabled={busy || !reason.trim()} className={primary}>Say no</button></div>
            </form></DialogContent></Dialog>
    );
}

function Give({ branches, first, onClose, onLink }) {
    const [customer, setCustomer] = useState(first);
    const [data, setData] = useState({ name: '', login: first?.email ?? first?.phone ?? '', branch_id: '' });
    const [error, setError] = useState(null);
    const [busy, setBusy] = useState(false);
    const set = (k) => (e) => setData({ ...data, [k]: e.target.value });
    async function save(e) {
        e.preventDefault(); setBusy(true); setError(null);
        try { onLink((await window.axios.post(route('sales.online-orders.people.store'), { ...data, branch_id: data.branch_id || null, customer_id: customer.id })).data); } catch (x) { setError(x.response?.data?.message ?? 'That did not work. Try again.'); }
        setBusy(false);
    }
    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}><DialogContent><DialogHeader><DialogTitle>Give a customer access</DialogTitle><DialogDescription>You get a link for them. With it they choose their own password.</DialogDescription></DialogHeader>
            <form className="space-y-4 text-base text-slate-900" onSubmit={save}>
                <div><p className="mb-1 font-medium">Which customer?</p><CustomerSearch value={customer} onChange={setCustomer} /></div>
                <label className="block font-medium">Name of the person<input value={data.name} maxLength={120} onChange={set('name')} className={`${input} mt-1`} /></label>
                <label className="block font-medium">Their email address or cell number<input value={data.login} maxLength={150} autoCapitalize="none" onChange={set('login')} className={`${input} mt-1`} /><span className="font-normal">They log in with this.</span></label>
                {branches.length > 1 && <label className="block font-medium">Their orders go to<Select value={data.branch_id} onChange={set('branch_id')} className={`${input} mt-1`}><option value="">The branch where I work now</option>{branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</Select></label>}
                {error && <p role="alert" className="text-red-800">{error}</p>}
                <div className="flex justify-end gap-3"><button type="button" onClick={onClose} className={quiet}>Back</button><button disabled={busy || !customer || !data.name.trim() || !data.login.trim()} className={primary}>Make the link</button></div>
            </form></DialogContent></Dialog>
    );
}

function TheLink({ link, name, whatsapp, onClose }) {
    const [copied, setCopied] = useState(false);
    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}><DialogContent><DialogHeader><DialogTitle>The link for {name}</DialogTitle><DialogDescription>It works once. Give it only to this person.</DialogDescription></DialogHeader>
            <input readOnly value={link} aria-label="The link" onFocus={(e) => e.target.select()} className={input} />
            <div className="flex flex-wrap justify-end gap-3">
                <button type="button" className={quiet} onClick={() => navigator.clipboard?.writeText(link).then(() => setCopied(true))}><Copy className="h-5 w-5" />{copied ? 'Copied' : 'Copy'}</button>
                {whatsapp && <a href={whatsapp} target="_blank" rel="noreferrer" className={primary}><MessageCircle className="h-5 w-5" />Send on WhatsApp</a>}
            </div></DialogContent></Dialog>
    );
}
