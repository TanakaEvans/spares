import { Head } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/finance';
import ListToolbar from '@/Components/ListToolbar';
import MoneyDisplay from '@/Components/MoneyDisplay';
import EntityLink from '@/Components/EntityLink';
import { useListFilter } from '@/lib/listFilters';

export default function CoaIndex({ accounts, groups, filters = {} }) {
    const filter = useListFilter('finance.coa.index', filters);
    const byType = Object.keys(groups).map((type) => ({
        type,
        label: groups[type],
        rows: accounts.filter((a) => a.type === type),
    }));

    return (
        <ModuleLayout
            navConfig={navConfig}
            title="Chart of accounts"
            breadcrumbs={[{ label: 'Money', href: route('modules.show', 'finance') }, { label: 'Chart of accounts' }]}
        >
            <Head title="Chart of accounts" />

            <div className="max-w-4xl space-y-6">
                <ListToolbar
                    filters={filters}
                    onFilter={filter}
                    searchPlaceholder="Code, name or category…"
                    searchClass="w-64"
                />
                {byType.map((group) => group.rows.length > 0 && (
                    <div key={group.type} className="rounded-xl border border-slate-100 bg-white overflow-hidden">
                        <div className="px-4 py-2.5 border-b border-slate-100 bg-slate-50">
                            <h2 className="text-base font-semibold text-slate-900">{group.label}</h2>
                        </div>
                        <table className="w-full text-sm">
                            <tbody className="divide-y divide-slate-50">
                                {group.rows.map((a) => (
                                    <tr key={a.id} className={`hover:bg-slate-50 ${!a.is_active ? 'opacity-50' : ''}`}>
                                        <td className="px-4 py-2 w-20"><EntityLink type="gl_account" number={a.account_code} label={a.account_code} mono muted /></td>
                                        <td className="px-2 py-2">
                                            <EntityLink type="gl_account" number={a.account_code} label={a.name} className="font-medium" />
                                            {a.is_control_account && <span className="ml-2 rounded bg-indigo-50 px-1.5 py-0.5 text-xs font-semibold uppercase text-indigo-600">control</span>}
                                            {!a.allow_direct_posting && <span className="ml-1 text-xs text-slate-600">filled by the system</span>}
                                        </td>
                                        <td className="px-4 py-2 text-right tabular-nums text-slate-700">
                                            <MoneyDisplay amount={a.balance} />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ))}
            </div>
        </ModuleLayout>
    );
}
