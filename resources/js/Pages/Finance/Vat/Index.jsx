import { Head, router, useForm } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/finance';
import DataTable from '@/Components/DataTable';
import MoneyDisplay from '@/Components/MoneyDisplay';
import StatusBadge from '@/Components/StatusBadge';
import { StatTile } from '@/Components/Charts';
import EntityLink from '@/Components/EntityLink';
import { useListFilter } from '@/lib/listFilters';
import { taxOffice } from '@/lib/local';

const names = { standard: 'Normal VAT', zero: 'Zero-rated', exempt: 'Exempt' };

export default function VatIndex({ preview, returns, filters, companyName }) {
    const { data, setData, post, processing } = useForm({ from: filters.from, to: filters.to });
    const filter = useListFilter('finance.vat.index', filters);

    function apply(params) {
        router.get(route('finance.vat.index'), { ...filters, ...params }, { preserveState: true, replace: true });
    }
    const input = 'rounded-lg border border-slate-300 px-3 py-2 text-sm';

    return (
        <ModuleLayout navConfig={navConfig} title={companyName ? `VAT return: ${companyName}` : 'VAT return'}
            breadcrumbs={[{ label: 'Money', href: route('modules.show', 'finance') }, { label: 'VAT Returns' }]}>
            <Head title="VAT return" />

            <div className="max-w-3xl space-y-6">
                <div className="rounded-xl border border-slate-100 bg-white p-5 space-y-4">
                    <h2 className="text-base font-semibold text-slate-900">This period</h2>
                    <div className="flex flex-wrap items-center gap-3">
                        <label className="text-sm text-slate-500">From</label>
                        <input type="date" value={filters.from} onChange={(e) => { apply({ from: e.target.value }); setData('from', e.target.value); }} className={input} />
                        <label className="text-sm text-slate-500">to</label>
                        <input type="date" value={filters.to} onChange={(e) => { apply({ to: e.target.value }); setData('to', e.target.value); }} className={input} />
                    </div>
                    <div className="grid grid-cols-3 gap-3">
                        <StatTile label={<EntityLink type="gl_account" number={preview.accounts.output} label="VAT on sales" muted className="text-sm" />} value={preview.output_vat} money />
                        <StatTile label={<EntityLink type="gl_account" number={preview.accounts.input} label="VAT on what we bought" muted className="text-sm" />} value={preview.input_vat} money />
                        <StatTile label={preview.net_payable >= 0 ? `To pay to ${taxOffice()}` : `${taxOffice()} pays us`} value={Math.abs(preview.net_payable)} money tone={preview.net_payable >= 0 ? 'red' : 'emerald'} />
                    </div>
                    <table className="w-full text-base">
                        <thead><tr className="border-b border-slate-300 text-left text-slate-700"><th className="py-2 font-semibold">Sales less returns</th><th className="py-2 text-right font-semibold">Before VAT</th><th className="py-2 text-right font-semibold">VAT</th></tr></thead>
                        <tbody className="divide-y divide-slate-200 text-slate-900">
                            {preview.sales.map((l) => <tr key={`${l.type}-${l.rate}`}><td className="py-2">{names[l.type]}{l.type === 'standard' && ` ${l.rate}%`}</td><td className="py-2 text-right"><MoneyDisplay amount={l.excl} /></td><td className="py-2 text-right"><MoneyDisplay amount={l.vat} /></td></tr>)}
                            {preview.other_output !== 0 && <tr><td className="py-2">Not on an invoice (kept deposits, corrections)</td><td /><td className="py-2 text-right"><MoneyDisplay amount={preview.other_output} /></td></tr>}
                            {preview.sales.length === 0 && <tr><td colSpan={3} className="py-3 text-slate-700">No sales in this period.</td></tr>}
                        </tbody>
                    </table>
                    <div className="flex justify-end">
                        <button onClick={() => post(route('finance.vat.generate'))} disabled={processing}
                            className="rounded-lg bg-orange-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-orange-800 disabled:opacity-40">
                            {processing ? 'Saving…' : 'Save this return'}
                        </button>
                    </div>
                </div>

                <div className="rounded-xl border border-slate-100 bg-white overflow-hidden">
                    <div className="px-4 py-2.5 border-b border-slate-100"><h2 className="text-base font-semibold text-slate-900">Saved returns</h2></div>
                    <DataTable
                        columns={[
                            { key: 'reference', label: 'Reference', sortable: 'reference', render: (r) => <span className="font-mono font-semibold text-slate-800">{r.reference}</span> },
                            { key: 'period', label: 'Period', sortable: 'period_end', render: (r) => <span className="tabular-nums text-slate-600">{r.period}</span> },
                            { key: 'output_vat', label: 'Output', align: 'right', render: (r) => <MoneyDisplay amount={r.output_vat} /> },
                            { key: 'input_vat', label: 'Input', align: 'right', render: (r) => <MoneyDisplay amount={r.input_vat} /> },
                            { key: 'net_payable', label: 'Net', align: 'right', sortable: 'net_payable', render: (r) => <MoneyDisplay amount={r.net_payable} /> },
                            { key: 'status', label: 'Status', sortable: 'status', render: (r) => <StatusBadge status={r.status} /> },
                            { key: 'prepared_by', label: 'Prepared by', render: (r) => (r.prepared_by ? <EntityLink type="user" id={r.prepared_by.id} label={r.prepared_by.name} muted /> : '—') },
                            {
                                key: 'action', label: '', align: 'right', render: (r) => {
                                    const next = { draft: ['submit', 'Submit'], submitted: ['pay', 'Mark paid'] }[r.status];
                                    return next && (
                                        <button type="button" onClick={() => router.post(route('finance.vat.transition', r.id), { action: next[0] }, { preserveScroll: true })}
                                            className="rounded border border-slate-300 px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">{next[1]}</button>
                                    );
                                },
                            },
                        ]}
                        rows={returns.data}
                        pagination={returns}
                        sorting={{ filters, onFilter: filter }}
                        emptyTitle="No VAT returns yet"
                        emptyMessage="Choose the period above, then save the return."
                    />
                </div>
            </div>
        </ModuleLayout>
    );
}
