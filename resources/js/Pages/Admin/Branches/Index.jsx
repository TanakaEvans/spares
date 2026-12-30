import { Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import { crumbs, navConfig, primary } from '@/Components/MyBusiness';
import FindRows from '@/Components/FindRows';
import { useCan } from '@/lib/can';

export default function BranchesIndex({ branches, room }) {
    const { can } = useCan();
    return (
        <ModuleLayout navConfig={navConfig} title="Branches" breadcrumbs={crumbs({ label: 'Branches' })}
            actions={can('admin.branches.create') && <Link href={route('admin.branches.create')} className={primary}><Plus className="h-5 w-5" /> Add a branch</Link>}>
            <div className="max-w-4xl space-y-4">
                {room.limit !== null && <p className="text-base text-slate-700">Your plan has room for {room.limit}. You use {room.used}.</p>}
                <FindRows><ul className="divide-y divide-slate-200 rounded-xl border border-slate-200 bg-white">{branches.map((b) => (
                    <li key={b.id} className={`flex flex-wrap items-center gap-x-6 gap-y-1 p-4 text-base ${b.open ? '' : 'bg-slate-50 text-slate-600'}`}>
                        <span className="min-w-0 flex-1 basis-60"><Link href={route('admin.branches.show', b.id)} className="text-lg font-semibold text-orange-800 underline">{b.name}</Link><span className="block text-slate-600">{[b.company, b.city, b.phone].filter(Boolean).join(' · ')}</span></span>
                        <span>{!b.open ? 'Closed' : b.main ? 'Main branch' : ''}</span><span>{b.workshop ? 'Spares and workshop' : 'Spares'}</span><span>{b.people === 1 ? '1 person' : `${b.people} people`}</span>
                    </li>
                ))}</ul></FindRows>
            </div>
        </ModuleLayout>
    );
}
