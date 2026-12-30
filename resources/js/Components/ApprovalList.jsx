import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { input, primary, quiet } from '@/Components/MyBusiness';

export const Amount = ({ item }) => (item.amount > 0 ? <>, {item.percent ? `${item.amount}%` : <MoneyDisplay amount={item.amount} />}</> : null);

function Approval({ item }) {
    const [answer, setAnswer] = useState('');
    const [busy, setBusy] = useState(false);
    const decide = (yes) => router.post(route('my-business.approvals.decide', item.id), { yes, answer }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    return (
        <li className="space-y-3 py-4 first:pt-0 last:pb-0">
            <div>
                <p className="text-base font-semibold text-slate-900">{item.url ? <Link href={item.url} className="text-orange-800 underline">{item.label}</Link> : item.label}<Amount item={item} /></p>
                <p className="text-base text-slate-600">{item.by ?? 'Somebody'} asked {item.when}{item.branch && ` at ${item.branch}`}.{item.notes && ` “${item.notes}”`}{item.for && ` You answer for ${item.for}.`}</p>
                {item.answers.length > 0 && <p className="text-base text-slate-600">Already yes: {item.answers.map((a) => a.who).join(', ')}.</p>}
                {item.then.length > 0 && <p className="text-base text-slate-600">After you: {item.then.join(', then ')}.</p>}
            </div>
            <div className="flex flex-wrap gap-2">
                <input value={answer} maxLength={255} onChange={(e) => setAnswer(e.target.value)} placeholder={item.say_why ? 'Say why, when it is no' : 'Say why (if you want)'} aria-label={`Answer about ${item.label}`} className={`${input} min-w-48 flex-1`} />
                <button type="button" disabled={busy} onClick={() => decide(true)} className={primary}>Approve</button>
                <button type="button" disabled={busy} onClick={() => decide(false)} className={quiet}>No</button>
            </div>
        </li>
    );
}

/** What waits for this person's yes: the same on Home, Overview and Approvals. */
export default function ApprovalList({ items }) {
    return <ul className="divide-y divide-slate-200">{items.map((a) => <Approval key={`${a.id}-${a.answers.length}`} item={a} />)}</ul>;
}
