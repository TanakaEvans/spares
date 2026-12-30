import { Head } from '@inertiajs/react';
import { TrendingUp } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/purchasing';
import ListToolbar from '@/Components/ListToolbar';
import MoneyDisplay from '@/Components/MoneyDisplay';
import EntityLink from '@/Components/EntityLink';
import FindRows from '@/Components/FindRows';
import { useListFilter } from '@/lib/listFilters';

export default function PerformanceIndex({ rows, filters = {} }) {
    const filter = useListFilter('suppliers.performance.index', filters);
    return (
        <ModuleLayout navConfig={navConfig} title="Supplier scorecard"
            breadcrumbs={[{ label: 'Suppliers', href: route('modules.show', 'suppliers') }, { label: 'Supplier scorecard' }]}>
            <Head title="Supplier scorecard" />
            <div className="max-w-4xl mb-4">
                <ListToolbar
                    filters={filters}
                    onFilter={filter}
                    searchPlaceholder="Supplier name…"
                    searchClass="w-64"
                />
            </div>
            <div className="rounded-xl border border-slate-100 bg-white overflow-hidden max-w-4xl">
                <div className="px-4 py-2.5 border-b border-slate-100"><h2 className="text-base font-semibold text-slate-900">Delivery, spend & delivery time</h2></div>
                {rows.length === 0 ? (
                    <div className="py-10 text-center text-sm text-slate-600"><TrendingUp className="w-8 h-8 mx-auto mb-2 text-slate-500" />No purchasing activity yet.</div>
                ) : (
                    <FindRows><table className="w-full text-sm">
                        <thead>
                            <tr className="text-left text-xs text-slate-600 border-b border-slate-100">
                                <th className="px-4 py-2">Supplier</th>
                                <th className="px-2 py-2 text-right">Orders</th>
                                <th className="px-2 py-2 text-right">Goods received</th>
                                <th className="px-2 py-2 text-right">On-time</th>
                                <th className="px-2 py-2 text-right">Avg lead</th>
                                <th className="px-4 py-2 text-right">Spend</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-50">
                            {rows.map((r) => (
                                <tr key={r.supplier_id} className="hover:bg-slate-50">
                                    <td className="px-4 py-2"><EntityLink type="supplier" id={r.supplier_id} label={r.supplier} className="font-medium" /></td>
                                    <td className="px-2 py-2 text-right tabular-nums text-slate-500">{r.po_count}</td>
                                    <td className="px-2 py-2 text-right tabular-nums text-slate-500">{r.grn_count}</td>
                                    <td className={`px-2 py-2 text-right tabular-nums font-medium ${r.on_time_pct === null ? 'text-slate-600' : r.on_time_pct >= 90 ? 'text-emerald-600' : r.on_time_pct >= 70 ? 'text-amber-600' : 'text-red-600'}`}>{r.on_time_pct === null ? '—' : `${r.on_time_pct}%`}</td>
                                    <td className="px-2 py-2 text-right tabular-nums text-slate-500">{r.avg_lead_days === null ? '—' : `${r.avg_lead_days}d`}</td>
                                    <td className="px-4 py-2 text-right tabular-nums text-slate-700"><MoneyDisplay amount={r.spend} /></td>
                                </tr>
                            ))}
                        </tbody>
                    </table></FindRows>
                )}
            </div>
        </ModuleLayout>
    );
}
