import { Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import DataTable from '@/Components/DataTable';
import MoneyDisplay from '@/Components/MoneyDisplay';
import StatusBadge from '@/Components/StatusBadge';
import navConfig from '@/nav/system-admin';

const R = ({ n }) => <MoneyDisplay amount={n} currency={`${usePage().props.priceSign} `} />;
const quiet = 'min-h-11 rounded-lg border border-slate-300 bg-white px-4 text-base font-medium text-slate-800 hover:bg-slate-50';
const Card = ({ title, children }) => <section className="rounded-xl border border-slate-200 bg-white p-5"><h2 className="mb-3 text-lg font-semibold text-slate-900">{title}</h2>{children}</section>;

function Current({ plan, limits, bank, contact }) {
    const yearly = plan.period === 'year';
    return (
        <Card title={`${plan.name} plan`}>
            <p className="text-3xl font-bold"><R n={plan.price} /> <span className="text-base font-normal text-slate-600">{yearly ? 'a year' : 'a month'}, before VAT</span></p>
            <ul className="my-3 max-w-md space-y-1 text-slate-700">{plan.lines.map((l) => <li key={l.label} className="flex justify-between gap-4"><span>{l.label}</span><R n={l.amount} /></li>)}</ul>
            {plan.discount_pct > 0 && <p>You get {plan.discount_pct}% off.</p>}
            {plan.credit > 0 && <p>You have <R n={plan.credit} /> credit. It is used on your next invoice.</p>}
            <p className="font-medium">{plan.trial_ends_on ? `Free until ${plan.trial_ends_on}.` : `Paid period ends on ${plan.paid_until}.`}{plan.next && ` You move to ${plan.next} on ${plan.next_on}.`}</p>
            <p className="mt-3 text-slate-700">{limits.map((l) => `${l.label}: ${l.used}${l.limit ? ` of ${l.limit}` : ''}`).join(' · ')}</p>
            {bank ? (
                <dl className="mt-4 grid max-w-md grid-cols-[9rem_1fr] gap-y-1 rounded-lg bg-slate-50 p-4">
                    {[['Pay to', bank.bank_account_name], ['Bank', bank.bank_name], ['Account', bank.bank_account], ['Branch code', bank.bank_branch], ['Your reference', bank.reference]].map(([k, v]) => <div key={k} className="contents"><dt className="text-slate-600">{k}</dt><dd className="font-semibold">{v}</dd></div>)}
                </dl>
            ) : <p className="mt-4 text-slate-700">To pay, please contact us: {contact || 'use Ask for help at the top'}.</p>}
        </Card>
    );
}

function Change({ plan, plans, choice }) {
    const [period, setPeriod] = useState(choice?.period ?? plan.period);
    const [busy, setBusy] = useState(false);
    const look = (id, p = period) => router.get(route('my-business.plan'), { plan: id, period: p }, { preserveScroll: true, preserveState: true });
    return (
        <Card title="Change plan">
            <div className="mb-4 flex gap-2">{[['month', 'Pay every month'], ['year', 'Pay every year']].map(([k, l]) => <button key={k} type="button" aria-pressed={period === k} onClick={() => { setPeriod(k); if (choice) look(choice.plan_id, k); }} className={`${quiet} aria-pressed:border-orange-700 aria-pressed:text-orange-800`}>{l}</button>)}</div>
            <div className="grid gap-3 md:grid-cols-3">
                {plans.map((p) => {
                    const mine = p.id === plan.id && period === plan.period;
                    return (
                        <div key={p.id} className={`rounded-lg border p-4 ${choice?.plan_id === p.id ? 'border-orange-700' : 'border-slate-200'}`}>
                            <h3 className="text-lg font-semibold">{p.name}</h3><p className="text-slate-600">{p.description}</p>
                            <p className="my-2 text-xl font-bold"><R n={p[period]} /></p><p className="mb-3 text-sm text-slate-600">for you, {period === 'year' ? 'a year' : 'a month'}. {p.branches ? `Up to ${p.branches} ${p.branches === 1 ? 'branch' : 'branches'}` : 'Any number of branches'}, {p.users ? `up to ${p.users} people` : 'any number of people'}.</p>
                            {mine ? <strong>You have this</strong> : <button type="button" onClick={() => look(p.id)} className={quiet}>See what changes</button>}
                        </div>
                    );
                })}
            </div>
            {choice && (
                <div className="mt-4 rounded-lg border border-orange-300 bg-orange-50 p-4">
                    <h3 className="text-lg font-semibold">{choice.name}: what changes</h3>
                    <p>{choice.when === 'now' ? <>It starts now. {choice.pay_now > 0 && <>You pay <R n={choice.pay_now} /> before VAT for the days left. </>}After that you pay <R n={choice.then} /> {choice.period === 'year' ? 'a year' : 'a month'}.</> : <>It starts on {choice.on}. From then you pay <R n={choice.then} /> {choice.period === 'year' ? 'a year' : 'a month'}. Nothing to pay now.</>}</p>
                    {choice.lost?.length > 0 && <p className="mt-2">You will no longer have: <strong>{choice.lost.join(', ')}</strong>. Nothing you entered is deleted.</p>}
                    {choice.problem && <p role="alert" className="mt-2 font-medium text-red-800">{choice.problem}</p>}
                    <button type="button" disabled={busy || !!choice.problem} onClick={() => router.post(route('my-business.plan.change'), { plan_id: choice.plan_id, period: choice.period }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) })} className="mt-3 min-h-11 rounded-lg bg-orange-700 px-5 text-base font-medium text-white hover:bg-orange-800 disabled:opacity-50">Change to {choice.name}</button>
                </div>
            )}
        </Card>
    );
}

function Stop({ plan, keepDays }) {
    const [open, setOpen] = useState(false);
    const { data, setData, post, processing } = useForm({ reason: '' });
    if (plan.cancel_on) return <Card title="This shop is closing"><p className="mb-3">It stays open until {plan.cancel_on}. After that you can still download everything for {keepDays} days.</p><button type="button" onClick={() => router.post(route('my-business.plan.keep'))} className={quiet}>Keep my shop open</button></Card>;
    return (
        <Card title="Stop using SparesPro">
            {!open ? <button type="button" onClick={() => setOpen(true)} className={quiet}>I want to stop</button> : (
                <form onSubmit={(e) => { e.preventDefault(); post(route('my-business.plan.cancel'), { preserveScroll: true }); }} className="max-w-xl space-y-3">
                    <p>Your shop stays open until the end of what you have paid for. After that you can still download everything for {keepDays} days. Then everything is deleted.</p>
                    <label className="block font-medium">What should we have done better? (you may leave this empty)<textarea rows={3} value={data.reason} onChange={(e) => setData('reason', e.target.value)} className="mt-1 block w-full rounded-lg border border-slate-400 bg-white px-3 py-2 text-base" /></label>
                    <button disabled={processing} className="min-h-11 rounded-lg bg-red-700 px-5 font-semibold text-white">Stop at the end of the period</button><button type="button" onClick={() => setOpen(false)} className="ml-3 underline">No, go back</button>
                </form>
            )}
        </Card>
    );
}

export default function Plan({ private: isPrivate, plan, limits, plans, choice, addons, invoices, bank, contact, keep_days }) {
    const code = useForm({ code: '' });
    return (
        <ModuleLayout navConfig={navConfig} title="My plan" breadcrumbs={[{ label: 'My business', href: '/modules/system-admin' }, { label: 'My plan' }]}>
            {isPrivate ? <Card title="Your own agreement"><p>You have a private agreement with SparesPro. You may use everything. Questions? <Link href={route('help.ask')} className="text-orange-800 underline">Ask us</Link>.</p></Card> : (
                <div className="space-y-5">
                    <Current plan={plan} limits={limits} bank={bank} contact={contact} />
                    <Card title="Invoices from SparesPro">
                        <DataTable rows={invoices} emptyTitle="No invoices yet" columns={[
                            { key: 'number', label: 'Number', render: (i) => <a href={route('my-business.plan.invoice', i.id)} target="_blank" rel="noreferrer" className="font-medium text-orange-800 underline">{i.number}</a> },
                            { key: 'issued_on', label: 'Date' }, { key: 'due_on', label: 'Pay before' }, { key: 'total', label: 'Total', align: 'right', render: (i) => <R n={i.total} /> },
                            { key: 'owing', label: 'To pay', align: 'right', render: (i) => <R n={i.owing} /> }, { key: 'status', label: 'Status', render: (i) => <StatusBadge status={i.status} /> },
                        ]} />
                    </Card>
                    <Change plan={plan} plans={plans} choice={choice} />
                    {addons.length > 0 && <Card title="Add-ons"><ul className="divide-y divide-slate-100">{addons.map((a) => (
                        <li key={a.id} className="flex flex-wrap items-center gap-3 py-3"><div className="min-w-60 flex-1"><strong>{a.name}</strong><p className="text-slate-600">{a.description}{a.free_until && ` Free until ${a.free_until}.`}</p></div><span><R n={a.price} /> a month</span>
                            {!a.have ? <button type="button" onClick={() => router.post(route('my-business.plan.addon'), { addon_id: a.id }, { preserveScroll: true })} className={quiet}>Add</button>
                                : a.ends_on ? <span>Stops on {a.ends_on}</span> : <button type="button" onClick={() => router.delete(route('my-business.plan.addon-remove', a.item), { preserveScroll: true })} className={quiet}>Stop</button>}</li>
                    ))}</ul></Card>}
                    <Card title="Discount code"><form className="flex flex-wrap items-start gap-2" onSubmit={(e) => { e.preventDefault(); code.post(route('my-business.plan.code'), { preserveScroll: true, onSuccess: () => code.reset() }); }}><div><input aria-label="Discount code" value={code.data.code} onChange={(e) => code.setData('code', e.target.value.toUpperCase())} required className="min-h-11 rounded-lg border border-slate-400 bg-white px-3 text-base" />{code.errors.code && <p role="alert" className="text-red-700">{code.errors.code}</p>}</div><button disabled={code.processing} className={quiet}>Use it</button></form></Card>
                    <Stop plan={plan} keepDays={keep_days} />
                </div>
            )}
        </ModuleLayout>
    );
}
