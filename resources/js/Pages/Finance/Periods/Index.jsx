import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import ConfirmDialog from '@/Components/ConfirmDialog';
import MoneyDisplay from '@/Components/MoneyDisplay';
import StatusBadge from '@/Components/StatusBadge';
import { crumbs, day, navConfig, quiet } from '@/Components/MoneyPages';
import { useCan } from '@/lib/can';

export default function PeriodsIndex({ years, companyName }) {
    const { can } = useCan();
    const [ask, setAsk] = useState(null); // { period } or { year }
    const [busy, setBusy] = useState(false);
    const done = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => { setBusy(false); setAsk(null); } };
    const move = (p, action) => router.post(route('finance.periods.transition', p.id), { action }, done);
    const close = (p) => (p.open_work.length ? setAsk({ period: p }) : move(p, 'close'));
    const work = (p) => p.open_work.map((w) => `${w.count} ${w.text}`).join(', ');

    return (
        <ModuleLayout navConfig={navConfig} title={companyName ? `Close the month: ${companyName}` : 'Close the month'} breadcrumbs={crumbs({ label: 'Close the month' })}>
            <div className="max-w-4xl space-y-6">
                <p className="text-base text-slate-700">In a closed month nothing can be written or changed. You can open it again. A closed year stays closed for good.</p>
                {years.map((year) => (
                    <div key={year.id} className="overflow-hidden rounded-xl border border-slate-200 bg-white">
                        <div className="flex flex-wrap items-center gap-3 border-b border-slate-200 bg-slate-50 px-4 py-3">
                            <h2 className="text-lg font-semibold text-slate-900">{year.name}</h2><StatusBadge status={year.status} />
                            <span className="flex-1 text-right text-base text-slate-700">{year.closed && <>Closed {day(year.closed.at)}{year.closed.by && ` by ${year.closed.by}`}. Result <MoneyDisplay amount={year.result} className="font-semibold" /></>}</span>
                            {year.may_close && can('finance.periods.close-year') && <button type="button" disabled={year.periods.some((p) => p.status === 'open')} title={year.periods.some((p) => p.status === 'open') ? 'Close every month first' : undefined} onClick={() => setAsk({ year })} className={quiet}>Close the year</button>}
                        </div>
                        <table className="w-full text-base">
                            <tbody className="divide-y divide-slate-100">{year.periods.map((p) => (
                                <tr key={p.id}>
                                    <td className="w-36 px-4 py-2 font-medium text-slate-900">{p.name}</td>
                                    <td className="px-2 py-2"><StatusBadge status={p.status} /></td>
                                    <td className="px-2 py-2 text-sm text-slate-700">{p.open_work.map((w) => <span key={w.text} className="block">{can(w.route) ? <Link href={route(w.route, w.params)} className="text-orange-800 underline underline-offset-2">{w.count} {w.text}</Link> : `${w.count} ${w.text}`}</span>)}</td>
                                    <td className="px-4 py-2 text-right">{can('finance.periods.transition') && (p.status === 'open' ? <button type="button" onClick={() => close(p)} className={quiet}>Close</button> : p.status === 'closed' && <button type="button" onClick={() => move(p, 'reopen')} className={quiet}>Open again</button>)}</td>
                                </tr>))}</tbody>
                        </table>
                    </div>
                ))}
            </div>
            <ConfirmDialog open={!!ask} processing={busy} onCancel={() => setAsk(null)} title={ask?.year ? `Close ${ask.year.name} for good?` : `Close ${ask?.period?.name}?`} confirmLabel={ask?.year ? 'Close the year' : 'Close anyway'}
                message={ask?.year ? 'Nothing in this year can be changed after this, not even by us. Ask your accountant first. Something found later is written in the new year.' : ask ? `Still open: ${work(ask.period)}. They will count in a later month.` : ''}
                onConfirm={() => (ask.year ? router.post(route('finance.periods.close-year', ask.year.id), {}, done) : move(ask.period, 'close'))} />
        </ModuleLayout>
    );
}
