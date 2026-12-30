import { today } from '@/lib/local';
import { Link, router, useForm } from '@inertiajs/react';
import { Action, Badge, Card, Layout, Table, input, price } from './kit';
import Select from '@/Components/Select';

function BankLine({ line, businesses }) {
    const { data, setData, post, processing } = useForm({ business_id: line.suggested_business_id ?? '' });
    return (
        <form onSubmit={(e) => { e.preventDefault(); post(route('money.match', line.id), { preserveScroll: true }); }} className="flex flex-wrap items-center gap-2 border-b border-slate-100 py-2">
            <span className="w-28">{line.on_date.slice(0, 10)}</span><strong className="w-32 tabular-nums">{price(line.amount)}</strong><span className="min-w-48 flex-1">{line.description}</span>
            <Select aria-label="Which business paid" value={data.business_id} onChange={(e) => setData('business_id', e.target.value)} className={`${input} !mt-0 !w-72`}><option value="">Not for us: leave it out</option>{businesses.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</Select>
            <button disabled={processing} className="min-h-10 rounded-lg border border-slate-300 px-4 hover:bg-slate-50">{data.business_id ? 'Book it' : 'Leave out'}</button>
        </form>
    );
}

export default function Money({ show, invoices, lines, payments, businesses, months }) {
    const file = useForm({ file: null });
    const tab = (k, l) => <Link href={route('money.index', { show: k })} aria-current={show === k ? 'page' : undefined} className="min-h-10 content-center rounded-full border border-slate-300 px-4 aria-[current=page]:bg-orange-700 aria-[current=page]:text-white">{l}</Link>;
    return (
        <Layout title="Money" actions={<Action primary label="Enter a payment" url={route('money.pay')} fields={[{ name: 'business_id', label: 'Business', type: 'select', options: businesses.map((b) => [b.id, b.name]), required: true }, { name: 'amount', label: 'Amount', type: 'number', required: true }, { name: 'received_on', label: 'Received on', type: 'date', value: today(), required: true }, { name: 'reference', label: 'Reference' }]} />}>
            <div className="space-y-4">
                <Card title="Bank transfers" actions={
                    <form className="flex flex-wrap items-center gap-2" onSubmit={(e) => { e.preventDefault(); file.post(route('money.statement'), { preserveScroll: true, onSuccess: () => file.reset() }); }}>
                        <label className="text-sm">Bank statement (CSV) <input type="file" accept=".csv,text/csv" required onChange={(e) => file.setData('file', e.target.files[0])} /></label>
                        <button disabled={!file.data.file || file.processing} className="min-h-10 rounded-lg border border-slate-300 px-4 disabled:opacity-40">Load</button>{file.errors.file && <span role="alert" className="text-red-700">{file.errors.file}</span>}
                    </form>}>
                    <p className="mb-2 text-slate-600">Payments with a known reference are matched for you; check and press Book it.</p>
                    {lines.length === 0 ? <p>Nothing to match.</p> : lines.map((l) => <BankLine key={l.id} line={l} businesses={businesses} />)}
                </Card>
                <Card title="Invoices" actions={<div className="flex gap-2">{tab('open', 'To be paid')}{tab('all', 'All')}</div>}>
                    <Table head={['Number', 'Business', 'Date', 'Due', 'Total', 'To pay', 'Status', '']} rows={invoices.map((i) => [<a className="text-orange-800 underline" href={route('money.pdf', i.id)} target="_blank" rel="noreferrer">{i.number}</a>, <Link className="text-orange-800 underline" href={route('businesses.show', i.business_id)}>{i.business}</Link>, i.issued_on, i.due_on, price(i.total), price(i.owing), <Badge status={i.status} />,
                        i.kind === 'invoice' && i.status !== 'credited' && <Action danger label="Credit" url={route('money.credit', i.id)} text={`Makes a credit note for ${i.number}. What was paid on it is kept as credit.`} />])} />
                </Card>
                <div className="grid gap-4 xl:grid-cols-2">
                    <Card title="Money received by month"><Table head={['Month', 'Received']} rows={Object.entries(months).map(([m, n]) => [m, price(n)])} />
                        <form method="get" action={route('money.export')} className="mt-4 flex flex-wrap items-end gap-2"><label className="text-sm">From<input type="date" name="from" required defaultValue={`${today().slice(0, 7)}-01`} className={input} /></label><label className="text-sm">To<input type="date" name="to" required defaultValue={today()} className={input} /></label><button className="min-h-10 rounded-lg border border-slate-300 px-4">Download for our accountant</button></form></Card>
                    <Card title="Last payments"><Table head={['Date', 'Business', 'Amount', 'How']} rows={payments.map((p) => [p.on, p.business, price(p.amount), `${p.method} ${p.reference ?? ''}`])} /></Card>
                </div>
            </div>
        </Layout>
    );
}
