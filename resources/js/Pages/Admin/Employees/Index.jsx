import { Link } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import DataTable from '@/Components/DataTable';
import ListToolbar from '@/Components/ListToolbar';
import { crumbs, navConfig, primary } from '@/Components/MyBusiness';
import Select from '@/Components/Select';
import { useCan } from '@/lib/can';
import { useListFilter } from '@/lib/listFilters';

const WORDS = { active: 'Works here', inactive: 'Left', terminated: 'Left', suspended: 'Suspended' };

export default function EmployeesIndex({ employees, branches, filters = {} }) {
    const filter = useListFilter('admin.employees.index', filters);
    const { can } = useCan();
    return (
        <ModuleLayout navConfig={navConfig} title="Staff records" breadcrumbs={crumbs({ label: 'Staff records' })} actions={can('admin.employees.create') && <Link href={route('admin.employees.create')} className={primary}>Add a staff record</Link>}>
            <div className="space-y-4">
                <ListToolbar filters={filters} onFilter={filter} searchPlaceholder="Name, number or phone" searchClass="w-64">
                    {branches.length > 1 && <Select aria-label="Branch" value={filters.branch_id ?? ''} onChange={(e) => filter({ branch_id: e.target.value })} className="min-h-11 rounded-lg border border-slate-300 bg-white px-3 text-base"><option value="">Every branch</option>{branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</Select>}
                </ListToolbar>
                <DataTable rows={employees.data} pagination={employees} sorting={{ filters, onFilter: filter }} emptyTitle="No staff records" emptyMessage="Keep job, pay and next of kin here. Logins are on People." columns={[
                    { key: 'name', label: 'Name', sortable: 'first_name', render: (e) => <Link href={route('admin.employees.show', e.id)} className="text-base font-semibold text-orange-800 underline">{e.name}</Link> },
                    { key: 'number', label: 'Number', sortable: 'employee_number' }, { key: 'job', label: 'Job' }, { key: 'branch', label: 'Branch' }, { key: 'phone', label: 'Phone' },
                    { key: 'user_id', label: 'Can sign in', render: (e) => (e.user_id ? 'Yes' : 'No') }, { key: 'status', label: '', render: (e) => WORDS[e.status] ?? e.status },
                ]} />
            </div>
        </ModuleLayout>
    );
}
