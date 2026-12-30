import { useEffect, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { Banknote, PackageCheck, PackagePlus } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/sales';
import ConfirmDialog from '@/Components/ConfirmDialog';
import EntityLink from '@/Components/EntityLink';
import FormField from '@/Components/FormField';
import MoneyDisplay from '@/Components/MoneyDisplay';
import NextStep from '@/Components/NextStep';
import RecordDialog from '@/Components/RecordDialog';
import RelatedLinks from '@/Components/RelatedLinks';
import LaybyStatus from '@/Components/Sales/LaybyStatus';
import PaymentDialog from '@/Components/Sales/PaymentDialog';
import FindRows from '@/Components/FindRows';
import { useCan } from '@/lib/can';

const head = 'px-4 py-3 text-left font-semibold';

function Card({ title, children }) {
    return (
        <section className="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <h2 className="border-b border-slate-200 px-4 py-3 text-base font-semibold text-slate-900">{title}</h2>
            {children}
        </section>
    );
}

export default function LaybyShow({ layby }) {
    const { can } = useCan();
    const [asking, setAsking] = useState(false);
    const [amount, setAmount] = useState('');
    const [paying, setPaying] = useState(false);
    const [handing, setHanding] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);
    const [stopping, setStopping] = useState(false);
    const stop = useForm({ keep: 0 });
    const active = layby.status === 'active';
    const share = Math.min(100, Math.round((layby.deposit_paid / layby.total) * 100));
    const back = Math.max(0, layby.deposit_paid - Number(stop.data.keep || 0));

    useEffect(() => { setPaying(false); }, [layby.payments.length]);

    function handOver() {
        setBusy(true); setError(null);
        router.post(route('sales.laybys.hand-over', layby.id), {}, { onError: (e) => setError(Object.values(e)[0]), onFinish: () => { setBusy(false); setHanding(false); } });
    }

    const pay = { label: 'Take a payment', icon: Banknote, onClick: () => { setAmount(layby.balance.toFixed(2)); setAsking(true); } };
    const cancel = active && can('sales.laybys.cancel') ? { label: 'Cancel lay-by', onClick: () => setStopping(true) } : null;
    const mayPay = active && layby.balance > 0 && can('sales.laybys.payment');

    return (
        <ModuleLayout
            navConfig={navConfig}
            title={layby.layby_number}
            breadcrumbs={[
                { label: 'Sell', href: route('modules.show', 'sales') },
                { label: 'Lay-bys', href: route('sales.laybys.index') },
                { label: layby.layby_number },
            ]}
        >
            <Head title={layby.layby_number} />

            <div className="max-w-5xl space-y-6">
                <div>
                    <div className="flex flex-wrap items-center gap-3">
                        <h1 className="text-xl font-semibold text-slate-900">{layby.layby_number}</h1>
                        <LaybyStatus layby={layby} />
                    </div>
                    <p className="mt-1 text-base text-slate-700">
                        <EntityLink type="customer" id={layby.customer?.id} label={layby.customer?.name} className="font-medium" />
                        {' · started '}{layby.created_at}
                        {layby.branch && <> · <EntityLink type="branch" id={layby.branch.id} label={layby.branch.name} muted /></>}
                    </p>
                </div>

                {active && layby.goods === null && (
                    <NextStep main={can('sales.laybys.goods') ? { label: 'Put the goods on it', icon: PackagePlus, href: route('sales.laybys.create', { for: layby.id }) } : null} others={[mayPay ? pay : null, cancel]}>
                        this lay-by has no goods on it, so nothing is kept aside and no invoice can be made.
                    </NextStep>
                )}
                {active && layby.goods !== null && (layby.ready
                    ? <NextStep main={can('sales.laybys.hand-over') ? { label: 'Hand over the goods', icon: PackageCheck, onClick: () => setHanding(true) } : null} others={[cancel]}>all of it is paid. Hand over the goods; that makes the invoice.</NextStep>
                    : <NextStep main={mayPay ? pay : null} others={[cancel]}>take the next payment. <MoneyDisplay amount={layby.balance} /> is still to pay.</NextStep>)}
                {layby.status === 'completed' && <NextStep done>Finished{layby.ended_on && ` on ${layby.ended_on}`}. {layby.invoice && <>The invoice is <EntityLink type="invoice" id={layby.invoice.id} label={layby.invoice.document_number} />.</>}</NextStep>}
                {layby.status === 'cancelled' && <NextStep done>Cancelled{layby.ended_on && ` on ${layby.ended_on}`}. {layby.kept > 0 && <>The shop kept <MoneyDisplay amount={layby.kept} />.</>}</NextStep>}
                {error && <p role="alert" className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-base text-red-800">{error}</p>}

                <div className="rounded-xl border border-slate-200 bg-white p-5">
                    <dl className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        {[['Total', layby.total], ['Paid', layby.deposit_paid], ['Still to pay', active ? layby.balance : 0]].map(([label, n]) => (
                            <div key={label}><dt className="text-sm text-slate-700">{label}</dt><dd className="text-2xl font-semibold tabular-nums text-slate-900"><MoneyDisplay amount={n} /></dd></div>
                        ))}
                    </dl>
                    <div className="mt-4 h-2.5 overflow-hidden rounded-full bg-slate-200" role="progressbar" aria-label="Paid" aria-valuenow={share} aria-valuemin={0} aria-valuemax={100}>
                        <div className="h-full rounded-full bg-emerald-600" style={{ width: `${share}%` }} />
                    </div>
                </div>

                {layby.notes && <p className="rounded-xl border border-slate-200 bg-white p-4 text-base text-slate-800">{layby.notes}</p>}

                {layby.goods?.length > 0 && (
                    <Card title="Goods">
                        <div className="overflow-x-auto">
                            <FindRows><table className="w-full text-base">
                                <thead><tr className="border-b border-slate-200 text-sm text-slate-700"><th className={head}>Part</th><th className={`${head} text-right`}>Qty</th><th className={`${head} text-right`}>Total</th></tr></thead>
                                <tbody className="divide-y divide-slate-200">
                                    {layby.goods.map((g) => (
                                        <tr key={g.id}>
                                            <td className="px-4 py-3"><EntityLink type="part" id={g.part_id} label={g.part_number} mono className="font-semibold" /><span className="block text-sm text-slate-700">{g.description}</span></td>
                                            <td className="px-4 py-3 text-right tabular-nums">{g.qty}</td>
                                            <td className="px-4 py-3 text-right font-medium tabular-nums"><MoneyDisplay amount={g.total} /></td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table></FindRows>
                        </div>
                    </Card>
                )}

                <Card title="Payments">
                    {layby.payments.length === 0 ? <p className="px-4 py-6 text-base text-slate-700">Nothing paid yet.</p> : (
                        <ul className="divide-y divide-slate-200">
                            {layby.payments.map((p) => (
                                <li key={p.id} className="flex items-center justify-between gap-4 px-4 py-3 text-base text-slate-900">
                                    <span>{p.paid_on}<span className="block text-sm text-slate-700">{p.paid.name}{p.reference && ` · ${p.reference}`}{p.paid.amount_fc !== null && <> · <MoneyDisplay amount={p.paid.amount_fc} currency={p.paid.symbol} /></>}</span></span>
                                    <span className="text-right font-medium tabular-nums"><MoneyDisplay amount={p.amount} />{p.given_back > 0 && <span className="block text-sm font-normal text-slate-700">given back <MoneyDisplay amount={p.given_back} /></span>}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>

                <RelatedLinks
                    groups={[
                        { title: 'Customer', items: layby.customer ? [{ type: 'customer', id: layby.customer.id, label: layby.customer.name }] : [] },
                        { title: 'Invoice', items: layby.invoice ? [{ type: 'invoice', id: layby.invoice.id, label: layby.invoice.document_number, mono: true }] : [] },
                    ]}
                />
            </div>

            <RecordDialog open={asking} onClose={() => setAsking(false)} title="Take a payment" description="The money is held for the customer until the goods are collected." submitLabel="Next: how is it paid?"
                submitDisabled={!(Number(amount) > 0) || Number(amount) > layby.balance + 0.004} onSubmit={() => { setAsking(false); setPaying(true); }}>
                <FormField label="How much?" htmlFor="lb-amount" error={Number(amount) > layby.balance + 0.004 ? 'This is more than what is still to pay.' : undefined}>
                    <input id="lb-amount" autoFocus type="number" min="0.01" step="0.01" value={amount} onChange={(e) => setAmount(e.target.value)} />
                </FormField>
            </RecordDialog>
            <PaymentDialog open={paying} onClose={() => setPaying(false)} title={`Payment on ${layby.layby_number}`} subtitle={layby.customer?.name} total={Number(amount) || 0} submitTo={route('sales.laybys.payment', layby.id)} />
            <ConfirmDialog open={handing} title="Hand over the goods?" message="The goods leave the shop and the invoice is made." confirmLabel="Hand over" processing={busy} onConfirm={handOver} onCancel={() => setHanding(false)} />
            <RecordDialog open={stopping} onClose={() => setStopping(false)} title="Cancel this lay-by?" description="The goods can be sold again. The money goes back the way it came." submitLabel="Cancel the lay-by" processing={stop.processing}
                submitDisabled={Number(stop.data.keep || 0) > layby.deposit_paid} onSubmit={() => stop.post(route('sales.laybys.cancel', layby.id), { preserveScroll: true, onSuccess: () => setStopping(false) })}>
                <FormField label="The shop keeps" htmlFor="lb-keep" error={stop.errors.keep} help="Leave it at 0 to give everything back. The law may limit what a shop can keep.">
                    <input id="lb-keep" type="number" min="0" max={layby.deposit_paid} step="0.01" value={stop.data.keep} onChange={(e) => stop.setData('keep', e.target.value)} />
                </FormField>
                <p className="text-base text-slate-900">Give back to the customer: <strong className="font-semibold tabular-nums"><MoneyDisplay amount={back} /></strong></p>
            </RecordDialog>
        </ModuleLayout>
    );
}
