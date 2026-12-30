import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import MoneyDisplay from '@/Components/MoneyDisplay';
import { BalanceLine, InOutBars } from '@/Components/Charts';
import { Card, More, crumbs, navConfig, quiet } from '@/Components/MoneyPages';
import { useCan } from '@/lib/can';

function Line({ label, amount, href, bad }) {
    const body = <><span className="flex-1">{label}</span><MoneyDisplay amount={amount} decimals={0} className={`font-semibold ${bad && amount > 0 ? 'text-red-700' : ''}`} /></>;
    const cls = 'flex min-h-11 items-center gap-3 text-base text-slate-800';
    return <li>{href ? <Link href={href} className={`${cls} hover:text-orange-800 hover:underline`}>{body}</Link> : <span className={cls}>{body}</span>}</li>;
}

function Block({ title, total, children }) {
    return <Card><h2 className="text-base font-semibold text-slate-600">{title}</h2><p className="mb-2 text-3xl font-bold text-slate-900"><MoneyDisplay amount={total} decimals={0} /></p><ul>{children}</ul></Card>;
}

export default function Today({ have, owed, owe, month, forecast, do_today: todo, monthName, monthStart, today, budget }) {
    const { can } = useCan();
    const to = (name, params) => (can(name) ? route(name, params) : null);
    const people = (n, one, many) => (n === 1 ? `1 ${one}` : `${n} ${many}`);
    const kept = month.in - month.out;
    return (
        <ModuleLayout navConfig={navConfig} title="Money today" breadcrumbs={crumbs({ label: 'Money today' })}>
            <div className="max-w-6xl space-y-5">
                {todo.length > 0 && <Card title="Do today">
                    <ul className="divide-y divide-slate-200">{todo.map((t) => <li key={t.text} className="flex flex-wrap items-center gap-3 py-2"><span className="min-w-0 flex-1 basis-60 text-base text-slate-800">{t.text}</span><Link href={t.url} className={quiet}>{t.button}<ChevronRight className="h-5 w-5" /></Link></li>)}</ul>
                </Card>}
                <div className="grid gap-5 md:grid-cols-3">
                    <Block title="We have" total={have.total}>
                        <Line label="In the till" amount={have.till} href={to('finance.takings.index')} />
                        <Line label="Petty cash" amount={have.petty} href={to('finance.petty-cash.index')} />
                        {have.banks?.map((b) => <Line key={b.id} label={b.label} amount={b.balance} href={to('finance.bank.index')} />)}
                    </Block>
                    <Block title="Owed to us" total={owed.total}>
                        <Line label="Late" amount={owed.late} bad href={to('finance.owed-to-us.index', { show: 'late' })} />
                        <li className="flex min-h-11 items-center text-base text-slate-700">{people(owed.people, 'customer', 'customers')}</li>
                        {can('finance.owed-to-us.index') && <li><More href={route('finance.owed-to-us.index')}>See who owes us</More></li>}
                    </Block>
                    <Block title="We owe" total={owe.total}>
                        <Line label="Late" amount={owe.late} bad href={to('finance.we-owe.index')} />
                        <Line label="Due in the next 7 days" amount={owe.soon} href={to('finance.we-owe.index')} />
                        {can('finance.we-owe.index') && <li><More href={route('finance.we-owe.index')}>See whom we owe</More></li>}
                    </Block>
                </div>
                {have.total === 0 && month.in === 0 && can('finance.owner-money.index') && <Card title="Start here">
                    <p className="text-base text-slate-700">Tell the system how much money is in the till and the bank now, so these figures are right from today.</p><More href={route('finance.owner-money.index')}>Enter the money we already have</More></Card>}
                <div className="grid gap-5 lg:grid-cols-2">
                    <Card title={`${monthName} so far`}>
                        <p className="mb-4 text-base text-slate-800">In <MoneyDisplay amount={month.in} decimals={0} className="font-semibold" />, out <MoneyDisplay amount={month.out} decimals={0} className="font-semibold" />. {kept >= 0 ? 'Kept ' : 'More went out than came in: '}<MoneyDisplay amount={Math.abs(kept)} decimals={0} className="font-semibold" />.</p>
                        {month.weeks.length > 0 ? <InOutBars weeks={month.weeks} /> : <p className="text-base text-slate-600">No money moved yet this month.</p>}
                        <p className="mt-4 text-sm text-slate-600">Money that really came in and went out. Sales on account count when the customer pays.</p>
                    </Card>
                    <Card title="Where it went">
                        {month.went.length === 0 ? <p className="text-base text-slate-600">Nothing went out yet this month.</p>
                            : <ul>{month.went.slice(0, 8).map((w) => <Line key={w.account_id} label={w.label} amount={w.amount} href={w.label === 'Suppliers paid' ? to('finance.payments.index', { date_from: monthStart, date_to: today }) : to('finance.expenses.index', { kind: w.account_id, date_from: monthStart, date_to: today })} />)}</ul>}
                        {can('finance.reports.expenses') && <More href={route('finance.reports.expenses')}>Compare with other months</More>}
                    </Card>
                </div>
                {budget && <Card title={`Budget for ${monthName}`}>
                    <p className="text-base text-slate-800">Costs so far <MoneyDisplay amount={budget.real} decimals={0} className="font-semibold" /> of <MoneyDisplay amount={budget.budget} decimals={0} className="font-semibold" /> planned for the whole month.</p>
                    {budget.over.length > 0 && <ul className="mt-2">{budget.over.map((o) => <Line key={o.name} label={`${o.name}: over by`} amount={o.by} bad />)}</ul>}
                    <More href={route('finance.reports.budget')}>Compare budget and real</More>
                </Card>}
                {forecast && <Card title="The next 30 days">
                    <BalanceLine days={forecast.days} lowest={forecast.lowest} />
                    <p className="mt-3 text-base text-slate-800">Expected in <MoneyDisplay amount={forecast.in} decimals={0} className="font-semibold" />, to pay <MoneyDisplay amount={forecast.out} decimals={0} className="font-semibold" />.{forecast.lowest.amount < 0 && <strong className="text-red-700"> There will not be enough. Ask customers to pay sooner, or a supplier to wait.</strong>}</p>
                    <p className="mt-2 text-sm text-slate-600">An estimate. It counts what customers owe (as late as they usually pay), everyday sales of about <MoneyDisplay amount={forecast.sales_per_day} decimals={0} /> a day, and what we already know we must pay. New stock you still have to order is not in it.</p>
                </Card>}
            </div>
        </ModuleLayout>
    );
}
