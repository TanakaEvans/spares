import { router } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/reports';
import MoneyDisplay from '@/Components/MoneyDisplay';

const MADE = [['income', 'Income'], ['costs', 'Costs'], ['profit', 'Profit']];
const HAS = [['assets', 'What it has'], ['debts', 'What it owes'], ['own', 'What is the owner’s']];

function Table({ title, lines, report }) {
    const cell = 'px-4 py-2.5 text-right tabular-nums';
    return (
        <section className="overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <table className="w-full text-base">
                <thead><tr className="border-b border-slate-200 bg-slate-50 text-slate-900"><th scope="col" className="px-4 py-2.5 text-left font-semibold">{title}</th>{lines.map(([key, label]) => <th key={key} scope="col" className="px-4 py-2.5 text-right font-semibold">{label}</th>)}</tr></thead>
                <tbody className="divide-y divide-slate-200">
                    {report.companies.map((c) => <tr key={c.id}><th scope="row" className="px-4 py-2.5 text-left font-normal">{c.name}</th>{lines.map(([key]) => <td key={key} className={cell}><MoneyDisplay amount={c[key]} /></td>)}</tr>)}
                    <tr className="text-slate-700"><th scope="row" className="px-4 py-2.5 text-left font-normal">Between our companies, taken out</th>{lines.map(([key]) => <td key={key} className={cell}><MoneyDisplay amount={report.taken[key]} /></td>)}</tr>
                </tbody>
                <tfoot><tr className="border-t-2 border-slate-300 font-bold text-slate-900"><th scope="row" className="px-4 py-3 text-left">All together</th>{lines.map(([key]) => <td key={key} className={cell}><MoneyDisplay amount={report.group[key]} /></td>)}</tr></tfoot>
            </table>
        </section>
    );
}

export default function Group({ report }) {
    const go = (more) => router.get(route('reports.group'), { from: report.from, to: report.to, ...more }, { preserveState: true, replace: true });
    const input = 'min-h-11 rounded-lg border border-slate-300 bg-white px-3 text-base';
    const why = [
        [report.why.sold, 'They sold each other goods for this, without VAT.'],
        [report.why.debtors, 'Our companies owe this to each other, with VAT.'],
        [report.why.profit_on_shelf, 'Profit on goods one company sold to another that no customer has bought yet.'],
        [report.why.way_cost, 'Goods on the way between companies, at what they cost.'],
    ].filter(([n]) => Math.abs(n) > 0.004);

    return (
        <ModuleLayout navConfig={navConfig} title="All companies together" breadcrumbs={[{ label: 'Reports', href: route('modules.show', 'reports') }, { label: 'All companies together' }]}>
            <div className="max-w-5xl space-y-5">
                <div className="flex flex-wrap items-center gap-3 text-base">
                    <label className="flex items-center gap-2">From <input type="date" value={report.from} max={report.to} onChange={(e) => e.target.value && go({ from: e.target.value })} className={input} /></label>
                    <label className="flex items-center gap-2">to <input type="date" value={report.to} min={report.from} onChange={(e) => e.target.value && go({ to: e.target.value })} className={input} /></label>
                </div>
                <Table title="Made in these days" lines={MADE} report={report} />
                <Table title={'On the last day'} lines={HAS} report={report} />
                {Math.abs(report.difference) > 0.004 && <p role="status" className="rounded-lg border border-amber-300 bg-amber-50 p-4 text-base text-amber-900">What one company says it is owed and what the other says it owes are <MoneyDisplay amount={Math.abs(report.difference)} /> apart. Usually one of them wrote down a payment and the other did not yet. It is counted under <em>What it has</em>.</p>}
                {why.length > 0 && <section className="rounded-xl border border-slate-200 bg-white p-5"><h2 className="mb-3 text-lg font-semibold text-slate-900">What was taken out</h2>
                    <dl className="space-y-2 text-base">{why.map(([n, text]) => <div key={text} className="flex flex-wrap justify-between gap-x-6"><dt>{text}</dt><dd className="font-medium tabular-nums"><MoneyDisplay amount={n} /></dd></div>)}</dl></section>}
            </div>
        </ModuleLayout>
    );
}
