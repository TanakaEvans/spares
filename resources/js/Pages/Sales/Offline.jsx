import { place } from '@/lib/local';
import { useEffect, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { CheckCircle2, MonitorCheck, WifiOff } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import ConfirmDialog from '@/Components/ConfirmDialog';
import EntityLink from '@/Components/EntityLink';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { PinDialog } from '@/Components/OfflineBand';
import { Card, input, primary, quiet } from '@/Components/MyBusiness';
import FindRows from '@/Components/FindRows';
import navConfig from '@/nav/sales';
import { allSales, forgetTill, getMeta, setMeta, usable } from '@/offline/store';
import { people } from '@/offline/pin';
import { refreshCopy, registerWorker } from '@/offline/sync';

const when = (d) => (d ? new Date(d).toLocaleString(place(), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : 'never');

function ThisPc({ branch, tills }) {
    const user = usePage().props.auth.user;
    const [here, setHere] = useState(undefined);
    const [name, setName] = useState('Counter');
    const [state, setState] = useState(null);
    const [error, setError] = useState(null);
    const [pin, setPin] = useState(false);
    const look = async () => setHere(usable ? { till: await getMeta('till'), shop: await getMeta('shop'), stopped: await getMeta('stopped'), pin: (await people()).some((p) => p.id === user.id), waiting: (await allSales()).length } : null);
    useEffect(() => { look(); }, []);

    async function setUp(e) {
        e.preventDefault(); setError(null);
        try {
            if ((await allSales()).length) throw new Error('This PC still has sales to send. Wait until they are sent.');
            setState('Setting up…');
            await registerWorker();
            const { data } = await window.axios.post(route('sales.offline.register'), { name });
            await forgetTill();
            await setMeta('till', data);
            navigator.storage?.persist?.();
            setState('Copying the price list…');
            await refreshCopy(true);
            await look(); setPin(true);
            router.reload({ only: ['tills'] });
        } catch (x) { setError(x.response?.data?.message ?? x.message ?? 'That did not work. Try again.'); }
        setState(null);
    }
    if (here === undefined) return null;
    if (here === null) return <Card title="This PC"><p className="text-base text-slate-700">This browser cannot sell without internet. Use Chrome or Edge, on the secure address (https) of your shop.</p></Card>;
    const known = here.till && !here.stopped && tills.find((t) => t.id === here.till.id && t.is_active);
    if (known) return (
        <Card title="This PC">
            <p className="flex items-center gap-2 text-base text-slate-800"><MonitorCheck className="h-6 w-6 text-green-700" /><span><strong>{known.name}</strong> is ready. {here.shop ? `Prices of ${when(here.shop.at)}.` : 'The price list is not here yet.'} {here.waiting > 0 && `${here.waiting} sales wait to be sent.`}</span></p>
            <div className="mt-4 flex flex-wrap gap-2"><a href="/sell-offline" className={quiet}>Try it now</a><button type="button" onClick={() => setPin(true)} className={quiet}>{here.pin ? 'Change my PIN' : 'Choose my PIN'}</button></div>
            <PinDialog user={user} open={pin} onClose={() => { setPin(false); look(); }} />
        </Card>
    );
    return (
        <Card title="Let this PC sell without internet">
            <p className="mb-4 text-base text-slate-700">Do this on the PC at the counter of {branch.name}. It keeps the price list, so cash and card sales go on when the line is down. They are sent when it is back.</p>
            <form onSubmit={setUp} className="flex flex-wrap items-end gap-3"><label className="block"><span className="mb-1 block text-base font-medium text-slate-900">Name of this till</span><input value={name} maxLength={60} onChange={(e) => setName(e.target.value)} className={input} /></label><button disabled={!!state || !name.trim()} className={primary}>{state ?? 'Set up this PC'}</button></form>
            {error && <p role="alert" className="mt-3 text-base text-red-700">{error}</p>}
        </Card>
    );
}

export default function Offline({ branch, tills, check }) {
    const [stop, setStop] = useState(null);
    const post = (name, id) => router.post(route(name, id), {}, { preserveScroll: true, onFinish: () => setStop(null) });
    return (
        <ModuleLayout navConfig={navConfig} title="Selling without internet" breadcrumbs={[{ label: 'Sell', href: '/modules/sales' }, { label: 'Selling without internet' }]}>
            <div className="max-w-4xl space-y-5">
                <Card title="Check these sales">
                    {check.length === 0 ? <p className="flex items-center gap-2 text-base text-slate-700"><CheckCircle2 className="h-6 w-6 text-green-700" />Nothing to look at.</p> : <FindRows><ul className="divide-y divide-slate-200">{check.map((s) => (
                        <li key={s.id} className="flex flex-wrap items-start gap-x-5 gap-y-2 py-3 text-base">
                            <div className="min-w-0 flex-1 basis-72"><strong>{s.document ? <EntityLink type="invoice" id={s.document.id} label={s.document.document_number} /> : s.number}</strong>, <MoneyDisplay amount={s.total} />{s.status !== 'saved' && <span className="ml-2 font-semibold text-red-700">not saved</span>}
                                <span className="block text-sm text-slate-600">{[when(s.at), s.till, s.seller].filter(Boolean).join(', ')}</span><ul className="mt-1 list-disc pl-5 text-slate-800">{(s.remarks ?? []).map((r) => <li key={r}>{r}</li>)}</ul></div>
                            {s.status !== 'saved' && <button type="button" onClick={() => post('sales.offline.retry', s.id)} className={quiet}>Try again</button>}
                            <button type="button" onClick={() => post('sales.offline.checked', s.id)} className={quiet}>{s.status === 'saved' ? 'Looked at' : 'I typed it in myself'}</button>
                        </li>))}</ul></FindRows>}
                </Card>
                <ThisPc branch={branch} tills={tills} />
                {tills.length > 0 && <Card title="All tills"><ul className="divide-y divide-slate-200">{tills.map((t) => (
                    <li key={t.id} className={`flex flex-wrap items-center gap-4 py-3 text-base ${t.is_active ? 'text-slate-900' : 'text-slate-600'}`}><span className="min-w-0 flex-1 basis-60"><strong>{t.name}</strong> ({t.code}), {t.branch}<span className="block text-sm text-slate-600">Last seen {when(t.seen)}{t.waiting > 0 && `, ${t.waiting} sales waiting`}</span></span>{t.is_active ? <button type="button" onClick={() => setStop(t)} className={quiet}><WifiOff className="h-5 w-5" />Stop</button> : 'stopped'}</li>))}</ul></Card>}
            </div>
            <ConfirmDialog open={stop !== null} title={`Stop ${stop?.name}?`} message="Do this when the PC is replaced, sold or stolen. It can no longer sell without internet. Sales it already made are still taken in if it comes back." confirmLabel="Stop this till" destructive onCancel={() => setStop(null)} onConfirm={() => post('sales.offline.stop', stop.id)} />
        </ModuleLayout>
    );
}
