import { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import { Ban, CalendarCheck, CheckCircle2, Copy, FileText, HandCoins, Mail, MessageCircle, Send } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import DataTable from '@/Components/DataTable';
import EntityLink from '@/Components/EntityLink';
import ListToolbar from '@/Components/ListToolbar';
import MoneyDisplay from '@/Components/MoneyDisplay';
import RecordDialog from '@/Components/RecordDialog';
import ConfirmDialog from '@/Components/ConfirmDialog';
import RowActions from '@/Components/RowActions';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import { Card, Field, Pills, crumbs, day, input, navConfig, primary, quiet } from '@/Components/MoneyPages';
import FindRows from '@/Components/FindRows';
import { useListFilter } from '@/lib/listFilters';
import { useCan } from '@/lib/can';

const SHOW = [['', 'Everybody'], ['late', 'Late'], ['promised', 'Promised'], ['broken', 'Did not keep a promise'], ['quiet', 'Not asked for 14 days'], ['over', 'Above their limit']];

function Reminder({ customer, onClose }) {
    const [data, setData] = useState(null);
    const [tone, setTone] = useState('friendly');
    const [text, setText] = useState('');
    const [error, setError] = useState(null);
    const [busy, setBusy] = useState(false);
    useEffect(() => {
        window.axios.get(route('finance.owed-to-us.reminder', customer.customer_id)).then(({ data: d }) => {
            const first = customer.days_late > 60 ? 'final' : customer.days_late > 14 ? 'firm' : 'friendly';
            setData(d); setTone(first); setText(d.tones.find((t) => t.key === first).text);
        }).catch(() => setError('The reminder could not be made. Try again.'));
    }, [customer.customer_id]);
    const pick = (t) => { setTone(t.key); setText(t.text); };
    async function send(channel) {
        setBusy(true); setError(null);
        // Opened now, while the browser still sees the click; filled once the server has answered.
        const tab = channel === 'whatsapp' ? window.open('', '_blank') : null;
        try {
            if (channel === 'copy') await navigator.clipboard.writeText(text);
            const { data: d } = await window.axios.post(route('finance.owed-to-us.remind', customer.customer_id), { channel, tone, text });
            if (tab) tab.location = d.link;
            onClose({ whatsapp: 'WhatsApp is open. Press send there.', copy: 'Copied. Paste it where you want to send it.', email: 'The email is on its way.' }[channel]);
        } catch (e) {
            tab?.close();
            setError(e.response?.data?.message ?? 'That did not work. Try again.');
        }
        setBusy(false);
    }
    return (
        <Dialog open onOpenChange={() => onClose()}>
            <DialogContent className="bg-white sm:max-w-xl" aria-describedby={undefined}>
                <DialogHeader><DialogTitle className="text-xl font-semibold text-slate-900">Remind {customer.name}</DialogTitle></DialogHeader>
                {data && <div className="space-y-4">
                    <Pills label="How" items={data.tones.map((t) => [t.key, t.label])} value={tone} onPick={(k) => pick(data.tones.find((t) => t.key === k))} />
                    <textarea aria-label="Message" rows={6} value={text} onChange={(e) => setText(e.target.value)} className={`${input} py-2`} />
                    <div className="flex flex-wrap gap-2">
                        <button type="button" disabled={busy || !data.phone || !text.trim()} onClick={() => send('whatsapp')} className={primary}><MessageCircle className="h-5 w-5" />Open WhatsApp</button>
                        <button type="button" disabled={busy || !data.email || !text.trim()} onClick={() => send('email')} className={quiet}><Mail className="h-5 w-5" />Send email</button>
                        <button type="button" disabled={busy || !text.trim()} onClick={() => send('copy')} className={quiet}><Copy className="h-5 w-5" />Copy</button>
                    </div>
                    {(!data.phone || !data.email) && <p className="text-sm text-slate-600">{[!data.phone && 'No phone number', !data.email && 'No email address'].filter(Boolean).join(', ')} on this customer's page.</p>}
                </div>}
                {error && <p role="alert" className="text-base text-red-700">{error}</p>}
            </DialogContent>
        </Dialog>
    );
}

function Promise_({ customer, onClose }) {
    const [form, setForm] = useState({ amount: String(customer.total), promised_for: '', note: '' });
    const [errors, setErrors] = useState({});
    const [busy, setBusy] = useState(false);
    const set = (k) => (e) => setForm({ ...form, [k]: e.target.value });
    return (
        <RecordDialog open onClose={() => onClose()} title={`${customer.name} promised to pay`} submitLabel="Write it down" processing={busy} submitDisabled={!form.amount || !form.promised_for}
            onSubmit={() => router.post(route('finance.owed-to-us.promise', customer.customer_id), form, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onError: setErrors, onSuccess: () => onClose() })}>
            <Field label="How much?" error={errors.amount}><input type="number" min="0" step="0.01" value={form.amount} onChange={set('amount')} className={input} /></Field>
            <Field label="On which day?" error={errors.promised_for}><input type="date" value={form.promised_for} onChange={set('promised_for')} className={input} /></Field>
            <Field label="Note" error={errors.note}><input value={form.note} maxLength={200} onChange={set('note')} className={input} /></Field>
        </RecordDialog>
    );
}

export default function OwedToUs({ customers, totals, filters, leftOut }) {
    const { can } = useCan();
    const filter = useListFilter('finance.owed-to-us.index', filters);
    const [open, setOpen] = useState(null); // {what, row}
    const [said, setSaid] = useState(null);
    const [busy, setBusy] = useState(false);
    const promise = (p) => p && ({ open: <>Promised <MoneyDisplay amount={p.amount} decimals={0} /> on {day(p.for)}</>, broken: <span className="text-red-700">Did not pay on {day(p.for)} as promised</span>, part_kept: <span className="text-red-700">Paid only a part of the promise of {day(p.for)}</span> }[p.status]);
    const post = (name, params, data) => router.post(route(name, params), data, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setOpen(null); } });

    return (
        <ModuleLayout navConfig={navConfig} title="Who owes us" breadcrumbs={crumbs({ label: 'Who owes us' })}>
            <div className="space-y-5">
                <div className="flex flex-wrap items-end gap-x-8 gap-y-3">
                    <p className="text-base text-slate-700">Together<span className="block text-3xl font-bold text-slate-900"><MoneyDisplay amount={totals.total} decimals={0} /></span></p>
                    <p className="text-base text-slate-700">Late<span className={`block text-3xl font-bold ${totals.late > 0 ? 'text-red-700' : 'text-slate-900'}`}><MoneyDisplay amount={totals.late} decimals={0} /></span></p>
                    {can('finance.statements.run') && <button type="button" disabled={totals.total <= 0} onClick={() => setOpen({ what: 'statements' })} className={`${quiet} ml-auto`}><Send className="h-5 w-5" />Send statements to all</button>}
                </div>
                {said && <p role="status" className="flex items-center gap-2 rounded-lg bg-green-50 px-4 py-3 text-base text-green-900"><CheckCircle2 className="h-5 w-5" />{said}</p>}
                {leftOut?.length > 0 && <Card title="These have no email address"><p className="mb-2 text-base text-slate-700">Print their statement, or send it by WhatsApp.</p>
                    <FindRows><ul className="flex flex-wrap gap-x-6">{leftOut.map((c) => <li key={c.id}><a href={route('customers.statement', c.id)} target="_blank" rel="noreferrer" className="inline-flex min-h-11 items-center gap-2 font-medium text-orange-800 underline"><FileText className="h-5 w-5" />{c.name}</a></li>)}</ul></FindRows></Card>}
                <Pills label="Show" items={SHOW} value={filters.show} onPick={(show) => filter({ show, page: '' })} />
                <ListToolbar filters={filters} onFilter={filter} searchPlaceholder="Name or phone…" exportRoute="finance.owed-to-us.export" />
                <DataTable
                    columns={[
                        { key: 'name', label: 'Customer', render: (r) => <><EntityLink type="customer" id={r.customer_id} label={r.name} className="font-semibold" />{r.on_hold && <span className="ml-2 text-sm text-red-700">credit stopped</span>}<span className="block text-sm text-slate-600">{r.phone}</span></> },
                        { key: 'total', label: 'Owes', align: 'right', render: (r) => <><MoneyDisplay amount={r.total} className="font-semibold" />{r.over_limit && <span className="block text-sm text-red-700">above the limit</span>}</> },
                        { key: 'late', label: 'Late', align: 'right', render: (r) => (r.late > 0 ? <><MoneyDisplay amount={r.late} className="text-red-700" /><span className="block text-sm text-slate-600">{r.days_late} days</span></> : '—') },
                        { key: 'b60', label: '31–60', align: 'right', render: (r) => (r.b60 ? <MoneyDisplay amount={r.b60} decimals={0} /> : '—') },
                        { key: 'b90', label: '61–90', align: 'right', render: (r) => (r.b90 ? <MoneyDisplay amount={r.b90} decimals={0} /> : '—') },
                        { key: 'b90plus', label: 'Over 90', align: 'right', render: (r) => (r.b90plus ? <MoneyDisplay amount={r.b90plus} decimals={0} /> : '—') },
                        { key: 'last', label: 'Last paid', render: (r) => <>{day(r.last_paid)}<span className="block text-sm text-slate-700">{promise(r.promise)}</span></> },
                        { key: 'act', label: '', align: 'right', render: (r) => <span className="inline-flex items-center gap-1">
                            {can('finance.owed-to-us.remind') && <button type="button" onClick={() => { setSaid(null); setOpen({ what: 'remind', row: r }); }} className={quiet}>Remind</button>}
                            <RowActions label={`More for ${r.name}`} actions={[
                                can('finance.receipts.create') && { label: 'Take payment', icon: HandCoins, href: route('finance.receipts.create', { customer_id: r.customer_id }) },
                                can('finance.owed-to-us.promise') && { label: 'They promised to pay', icon: CalendarCheck, onSelect: () => setOpen({ what: 'promise', row: r }) },
                                can('customers.statement') && { label: 'Statement', icon: FileText, onSelect: () => window.open(route('customers.statement', r.customer_id), '_blank') },
                                can('customers.hold') && !r.on_hold && { label: 'Stop credit', icon: Ban, destructive: true, onSelect: () => setOpen({ what: 'stop', row: r }) },
                            ]} /></span> },
                    ]}
                    rows={customers.data.map((r) => ({ ...r, id: r.customer_id }))} pagination={customers} emptyTitle={filters.show || filters.search ? 'Nobody here' : 'Nobody owes us anything'} emptyIcon={HandCoins} />
            </div>
            {open?.what === 'remind' && <Reminder customer={open.row} onClose={(done) => { setOpen(null); if (done) { setSaid(done); router.reload({ only: ['customers'] }); } }} />}
            {open?.what === 'promise' && <Promise_ customer={open.row} onClose={() => setOpen(null)} />}
            <ConfirmDialog open={open?.what === 'stop'} title={`Stop credit for ${open?.row?.name}?`} message="They can still buy with cash or card. You can allow credit again on their page." confirmLabel="Stop credit" destructive processing={busy}
                onCancel={() => setOpen(null)} onConfirm={() => post('customers.hold', open.row.customer_id, { on_hold: true, hold_reason: 'Late with payments' })} />
            <ConfirmDialog open={open?.what === 'statements'} title="Send a statement to everybody who owes?" message="It goes by email to those with an address. The others are listed for you afterwards." confirmLabel="Send them" processing={busy}
                onCancel={() => setOpen(null)} onConfirm={() => post('finance.statements.run')} />
        </ModuleLayout>
    );
}
