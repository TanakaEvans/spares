import { useEffect, useState } from 'react';
import { Mail, MessageCircle, Send } from 'lucide-react';
import RecordDialog from '@/Components/RecordDialog';
import { day, Field, input, Pills, quiet } from '@/Components/MoneyPages';
import { useCan } from '@/lib/can';

/** Send a paper by WhatsApp or email. kind: invoice, quote, credit, statement, order, estimate. */
export default function SendButton({ kind, id, label = 'Send', className = quiet }) {
    const { can } = useCan();
    const [open, setOpen] = useState(false);
    const [said, setSaid] = useState(null);
    if (!can('documents.send.store')) return null;
    return (
        <>
            <button type="button" className={className} onClick={() => { setSaid(null); setOpen(true); }}><Send className="h-4 w-4" />{label}</button>
            {said && <span role="status" className="self-center text-base text-green-800">{said}</span>}
            {open && <SendDialog kind={kind} id={id} onClose={(done) => { setOpen(false); if (done) setSaid(done); }} />}
        </>
    );
}

const DONE = { whatsapp: 'WhatsApp is open. Press send there.', email: 'The email is on its way.', copy: 'Copied. Paste it where you want to send it.' };
const HOW = { whatsapp: 'On WhatsApp', email: 'By email', copy: 'Copied' };

export function SendDialog({ kind, id, onClose, onPrint }) {
    const [data, setData] = useState(null);
    const [channel, setChannel] = useState('whatsapp');
    const [to, setTo] = useState({ whatsapp: '', email: '' });
    const [text, setText] = useState('');
    const [error, setError] = useState(null);
    const [busy, setBusy] = useState(false);
    useEffect(() => {
        window.axios.get(route('documents.send.prepare', [kind, id])).then(({ data: d }) => {
            setData(d); setText(d.text); setTo({ whatsapp: d.phone ?? '', email: d.email ?? '' });
            if (!d.phone && d.email) setChannel('email');
        }).catch((e) => setError(e.response?.status === 403 ? 'You may not send this document.' : 'This did not open. Try again.'));
    }, [kind, id]);

    async function send() {
        setBusy(true); setError(null);
        // Opened now, while the browser still sees the click; filled once the server has answered.
        const tab = channel === 'whatsapp' ? window.open('', '_blank') : null;
        try {
            const { data: d } = await window.axios.post(route('documents.send.store', [kind, id]), { channel, to: channel === 'copy' ? null : to[channel], text });
            if (tab) tab.location = d.whatsapp;
            else if (channel === 'whatsapp') window.location.assign(d.whatsapp);
            if (channel === 'copy') await navigator.clipboard.writeText(d.text);
            onClose(DONE[channel]);
        } catch (e) {
            tab?.close();
            setError(e.response?.data?.message ?? 'That did not work. Try again.');
            setBusy(false);
        }
    }
    const stop = (send) => window.axios.delete(route('documents.send.stop', send.id)).then(() => setData({ ...data, before: data.before.map((b) => (b.id === send.id ? { ...b, works: false } : b)) })).catch(() => setError('The link could not be stopped. Try again.'));

    return (
        <RecordDialog open onClose={() => onClose()} onSubmit={send} processing={busy} submitDisabled={!data || !text.trim() || (channel !== 'copy' && !to[channel].trim())}
            title={data?.name ? `Send to ${data.name}` : 'Send'} submitLabel={{ whatsapp: 'Open WhatsApp', email: 'Send the email', copy: 'Copy the text' }[channel]}>
            {!data && !error && <p className="text-base text-slate-700">One moment…</p>}
            {data && <>
                <Pills label="How?" value={channel} onPick={setChannel} items={[['whatsapp', 'WhatsApp'], ['email', 'Email'], ['copy', 'Copy the text']]} />
                {channel === 'whatsapp' && <Field label="Cell number"><input type="tel" value={to.whatsapp} onChange={(e) => setTo({ ...to, whatsapp: e.target.value })} className={input} /></Field>}
                {channel === 'email' && <Field label="Email address"><input type="email" value={to.email} onChange={(e) => setTo({ ...to, email: e.target.value })} className={input} /></Field>}
                <Field label="Message"><textarea rows={6} value={text} onChange={(e) => setText(e.target.value)} className={input} /></Field>
                <p className="flex items-start gap-2 text-base text-slate-700">
                    {channel === 'email' ? <><Mail className="mt-1 h-4 w-4 shrink-0" />The document goes with it as a PDF.</>
                        : data.links ? <><MessageCircle className="mt-1 h-4 w-4 shrink-0" />A link to the document is put under the message.</>
                            : <><MessageCircle className="mt-1 h-4 w-4 shrink-0" />The document does not go with it. Print or save it first, and attach it in WhatsApp yourself.</>}
                </p>
                {onPrint && <button type="button" onClick={onPrint} className={quiet}>Give it on paper instead</button>}
                {data.before.length > 0 && <SentList title="Sent before" sends={data.before} onStop={stop} />}
            </>}
            {error && <p role="alert" className="text-base text-red-700">{error}</p>}
        </RecordDialog>
    );
}

/** What was sent, to whom, and whether they opened it. */
export function SentList({ title, sends, onStop, named = false }) {
    return (
        <section>
            <h3 className="text-base font-semibold text-slate-900">{title}</h3>
            <ul className="mt-1 divide-y divide-slate-200">
                {sends.map((s) => (
                    <li key={s.id} className="flex flex-wrap items-center justify-between gap-2 py-2 text-base text-slate-800">
                        <span>{named && <b className="font-medium">{s.number}. </b>}{HOW[s.channel]}{s.to && ` to ${s.to}`}, {day(s.at)}{s.by && `, ${s.by}`}{s.opened_at && <span className="text-green-800"> · opened {day(s.opened_at)}</span>}</span>
                        {onStop && s.works && <button type="button" onClick={() => onStop(s)} className="font-medium text-orange-800 underline underline-offset-2">Stop this link</button>}
                    </li>
                ))}
            </ul>
        </section>
    );
}
