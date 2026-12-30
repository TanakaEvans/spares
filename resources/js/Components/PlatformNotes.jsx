import { place } from '@/lib/local';
import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { CheckCircle2, Circle } from 'lucide-react';
import { useCan } from '@/lib/can';
import MoneyDisplay from '@/Components/MoneyDisplay';

const TONES = { red: 'border-red-300 bg-red-50 text-red-900', amber: 'border-amber-300 bg-amber-50 text-amber-900', blue: 'border-blue-300 bg-blue-50 text-blue-900' };
const time = (iso) => new Date(iso).toLocaleString(place(), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
const days = (date) => Math.ceil((new Date(`${date}T23:59:59`) - new Date()) / 86400000);

function Note({ tone, children, link }) {
    return (
        <p role="status" className={`mb-4 rounded-lg border px-4 py-3 text-base ${TONES[tone]}`}>
            {children} {link && <Link href={route(link)} className="font-semibold underline">{link === 'my-business.support' ? 'Answer' : 'My plan'}</Link>}
        </p>
    );
}

/** Striped and on every screen: nobody may take this for the real shop. */
function Practice({ home, tasks, copied_at: copied }) {
    const { can } = useCan();
    return (
        <section role="status" className="mb-4 rounded-lg border-4 border-dashed border-purple-700 bg-purple-50 px-4 py-3 text-base text-purple-950">
            <p className="flex flex-wrap items-center gap-x-4"><strong className="text-lg">{copied ? `TEST COPY of ${time(copied)}. Nothing you do here counts.` : 'PRACTICE. Nothing here is real.'}</strong><a href={home} className="font-semibold underline">Back to my real shop</a></p>
            {copied && <p className="mt-1">The names and figures are yours. Nothing is sent to anybody from here.</p>}
            <ul className="mt-2 flex flex-wrap gap-x-6 gap-y-1">{tasks.filter((t) => t.done || can(t.route)).map((t) => <li key={t.route} className="flex items-center gap-2">{t.done ? <><CheckCircle2 className="h-5 w-5 text-green-700" />{t.label}: done</> : <><Circle className="h-5 w-5" /><Link href={route(t.route)} className="font-semibold underline">{t.label}</Link></>}</li>)}</ul>
        </section>
    );
}

/** Notes from SparesPro on a hosted shop: only the owner hears about money, and never at the till. */
export default function PlatformNotes() {
    const { platform, licence } = usePage().props;
    const [seen, setSeen] = useState(() => { try { return JSON.parse(localStorage.getItem('platform.news') ?? '[]'); } catch { return []; } });
    const atTill = (route().current() ?? '').startsWith('sales.pos');
    if (licence?.until && (licence.status === 'limited' || (!atTill && (licence.status === 'late' || days(licence.until) <= 14)))) {
        return <Note tone={licence.status === 'limited' ? 'red' : 'amber'}>{licence.status === 'active' ? 'The SparesPro licence ends on' : 'The SparesPro licence ended on'} {licence.until}. {licence.status === 'limited' ? 'You can still sell and take money; other work waits for the new licence.' : 'Ask SparesPro for the new one.'} The owner loads it under My business, More, Licence.</Note>;
    }
    if (!platform) return null;
    const { status, owner, visit, news, practice } = platform;
    const hide = (id) => {
        const next = [...seen, id].slice(-50);
        setSeen(next);
        try { localStorage.setItem('platform.news', JSON.stringify(next)); } catch { /* shown again next time */ }
    };

    return (
        <>
            {practice && <Practice {...practice} />}
            {visit && (
                <p role="status" className={`mb-4 flex flex-wrap items-center gap-3 rounded-lg border px-4 py-3 text-base ${TONES.blue}`}>
                    You are here as SparesPro help until {time(visit.until)}. Everything you change is recorded.
                    <button type="button" onClick={() => router.post(route('support.leave'))} className="font-semibold underline">Leave this shop</button>
                </p>
            )}
            {status === 'limited' && <Note tone="red" link={owner && 'my-business.plan'}>SparesPro has not been paid. You can still sell and take payments; other work waits until it is paid.</Note>}
            {(status === 'paused' || status === 'closed') && <Note tone="red" link={owner && 'my-business.plan'}>This shop is {status}. You can read, print and download, but not change anything.</Note>}
            {!atTill && owner && (
                <>
                    {status === 'late' && <Note tone="amber" link="my-business.plan">Your SparesPro payment of <MoneyDisplay amount={owner.owing} currency="R" /> is late.</Note>}
                    {status === 'trial' && owner.trial_ends_on && days(owner.trial_ends_on) <= 7 && <Note tone="blue" link="my-business.plan">Your free trial ends on {owner.trial_ends_on}.</Note>}
                    {owner.cancel_on && status !== 'closed' && <Note tone="amber" link="my-business.plan">This shop closes after {owner.cancel_on}.</Note>}
                    {owner.asks > 0 && <Note tone="blue" link="my-business.support">SparesPro asks to come in and help.</Note>}
                    {owner.nearly.map((l) => <Note key={l.what} tone="blue" link="my-business.plan">You use {l.used} of the {l.limit} {l.what === 'users' ? 'people' : 'branches'} in your plan.</Note>)}
                </>
            )}
            {!atTill && news.filter((n) => !seen.includes(n.id)).map((n) => (
                <div key={n.id} role="status" className={`mb-4 flex items-start gap-3 rounded-lg border px-4 py-3 text-base ${TONES.blue}`}>
                    <p className="flex-1 whitespace-pre-line"><strong>{n.title}</strong>{'\n'}{n.body}</p>
                    <button type="button" onClick={() => hide(n.id)} className="shrink-0 font-semibold underline">I have read it</button>
                </div>
            ))}
        </>
    );
}
