import { Link } from '@inertiajs/react';
import { UserPlus } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import DataTable from '@/Components/DataTable';
import ListToolbar from '@/Components/ListToolbar';
import { crumbs, navConfig, primary } from '@/Components/MyBusiness';
import Select from '@/Components/Select';
import { useCan } from '@/lib/can';
import { useListFilter } from '@/lib/listFilters';

export default function PeopleIndex({ people, roles, filters = {} }) {
    const filter = useListFilter('auth.users.index', filters);
    const { can } = useCan();
    const select = 'min-h-11 rounded-lg border border-slate-300 bg-white px-3 text-base';
    return (
        <ModuleLayout navConfig={navConfig} title="People" breadcrumbs={crumbs({ label: 'People' })}
            actions={can('auth.users.create') && <Link href={route('auth.users.create')} className={primary}><UserPlus className="h-5 w-5" /> Add a person</Link>}>
            <div className="space-y-4">
                <ListToolbar filters={filters} onFilter={filter} searchPlaceholder="Name or username" searchClass="w-64">
                    <Select aria-label="What they do" value={filters.role ?? ''} onChange={(e) => filter({ role: e.target.value })} className={select}><option value="">Everybody</option>{roles.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}</Select>
                    <Select aria-label="Can sign in" value={filters.status ?? ''} onChange={(e) => filter({ status: e.target.value })} className={select}><option value="">On and off</option><option value="active">Can sign in</option><option value="inactive">Switched off</option></Select>
                </ListToolbar>
                <DataTable rows={people.data} pagination={people} sorting={{ filters, onFilter: filter }} emptyTitle="Nobody found" columns={[
                    { key: 'name', label: 'Name', sortable: 'name', render: (p) => <Link href={route('auth.users.show', p.id)} className="text-base font-semibold text-orange-800 underline">{p.name}</Link> },
                    { key: 'role', label: 'What they do', render: (p) => p.role || 'Nothing yet' },
                    { key: 'branches', label: 'Where' },
                    { key: 'last', label: 'Last signed in', sortable: 'last_login_at', render: (p) => p.last ?? (p.ready ? 'Not yet' : 'Has not started yet') },
                    { key: 'status', label: '', render: (p) => p.status !== 'active' && <span className="font-medium text-red-700">Switched off</span> },
                ]} />
            </div>
        </ModuleLayout>
    );
}
