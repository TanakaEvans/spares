import { Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import { crumbs, navConfig, primary } from '@/Components/MyBusiness';
import { useCan } from '@/lib/can';

export default function CompaniesIndex({ companyList }) {
    const { can } = useCan();
    return (
        <ModuleLayout navConfig={navConfig} title="Companies" breadcrumbs={crumbs({ label: 'Companies' })}
            actions={can('admin.companies.create') && <Link href={route('admin.companies.create')} className={primary}><Plus className="h-5 w-5" /> Add a company</Link>}>
            <ul className="max-w-4xl divide-y divide-slate-200 rounded-xl border border-slate-200 bg-white">{companyList.map((c) => (
                <li key={c.id} className="flex flex-wrap items-start gap-x-6 gap-y-1 p-4 text-base">
                    <span className="min-w-0 flex-1 basis-60"><Link href={route('admin.companies.show', c.id)} className="text-lg font-semibold text-orange-800 underline">{c.name}</Link>
                        <span className="block text-slate-600">{[c.trading_name, c.vat_number && `VAT ${c.vat_number}`, c.code && `Numbers start with ${c.code}`].filter(Boolean).join(' · ')}</span></span>
                    <span className="flex flex-wrap gap-x-3">{c.branches.length === 0 ? <span className="text-amber-800">No branch yet</span> : c.branches.map((b) => can('admin.branches.show') ? <Link key={b.id} href={route('admin.branches.show', b.id)} className="text-orange-800 underline">{b.name}</Link> : <span key={b.id}>{b.name}</span>)}</span>
                </li>
            ))}</ul>
        </ModuleLayout>
    );
}
