import { Link, router, useForm } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import FormField from '@/Components/FormField';
import UnsavedChanges from '@/Components/UnsavedChanges';
import { Card, crumbs, input, navConfig, primary, quiet } from '@/Components/MyBusiness';
import Select from '@/Components/Select';
import { useCan } from '@/lib/can';

const FIELDS = ['first_name', 'last_name', 'employee_number', 'national_id', 'phone', 'email', 'address', 'branch_id', 'department_id', 'job_title', 'hire_date', 'employment_type', 'salary', 'bank_name', 'bank_account', 'emergency_contact_name', 'emergency_contact_phone'];

export default function EmployeeForm({ employee, number, branches, departments }) {
    const { can } = useCan();
    const start = employee ?? { employee_number: number, branch_id: branches[0]?.id, employment_type: 'full_time' };
    const form = useForm(Object.fromEntries(FIELDS.map((f) => [f, start[f] ?? ''])));
    const { data, setData, errors } = form;
    const field = (name, label, props = {}) => <FormField label={label} htmlFor={`e-${name}`} required={props.required} error={errors[name]}><input id={`e-${name}`} type={props.type ?? 'text'} value={data[name]} onChange={(e) => setData(name, e.target.value)} className={input} /></FormField>;
    const select = (name, label, options, empty) => <FormField label={label} htmlFor={`e-${name}`} error={errors[name]}><Select id={`e-${name}`} value={data[name]} onChange={(e) => setData(name, e.target.value)} className={input}>{empty && <option value="">{empty}</option>}{options.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}</Select></FormField>;
    const title = employee ? `${employee.first_name} ${employee.last_name}` : 'Add a staff record';
    const save = (e) => { e.preventDefault(); employee ? form.patch(route('admin.employees.update', employee.id), { preserveScroll: true }) : form.post(route('admin.employees.store')); };
    const grid = 'grid gap-4 md:grid-cols-2';
    return (
        <ModuleLayout heading navConfig={navConfig} title={title} breadcrumbs={crumbs({ label: 'Staff records', href: route('admin.employees.index') }, { label: title })}>
            <UnsavedChanges when={form.isDirty && !form.processing} />
            <form onSubmit={save} className="max-w-3xl space-y-5">
                {employee && <div className="flex flex-wrap gap-2">
                    {employee.user_id ? can('auth.users.show') && <Link href={route('auth.users.show', employee.user_id)} className={quiet}>See their login</Link> : can('auth.users.create') && <Link href={route('auth.users.create', { employee: employee.id })} className={quiet}>Let them sign in</Link>}
                    {can('admin.employees.toggle-status') && <button type="button" onClick={() => router.patch(route('admin.employees.toggle-status', employee.id), {}, { preserveScroll: true })} className={quiet}>They left, or came back</button>}
                </div>}
                <Card title="The person"><div className={grid}>{field('first_name', 'First name', { required: true })}{field('last_name', 'Surname', { required: true })}{field('phone', 'Phone')}{field('email', 'Email')}{field('national_id', 'ID number')}{field('address', 'Address')}</div></Card>
                <Card title="The job"><div className={grid}>{select('branch_id', 'Branch', branches)}{field('job_title', 'Job')}{field('employee_number', 'Staff number', { required: true })}{field('hire_date', 'Started on', { type: 'date' })}
                    {select('employment_type', 'Kind of work', [{ id: 'full_time', name: 'Full time' }, { id: 'part_time', name: 'Part time' }, { id: 'contract', name: 'Contract' }, { id: 'intern', name: 'Learner' }])}
                    {departments.length > 0 && select('department_id', 'Department', departments, 'None')}</div></Card>
                <Card title="Pay"><div className={grid}>{field('salary', 'Pay per month', { type: 'number' })}{field('bank_name', 'Bank')}{field('bank_account', 'Account number')}</div></Card>
                <Card title="Who to call in an emergency"><div className={grid}>{field('emergency_contact_name', 'Name')}{field('emergency_contact_phone', 'Phone')}</div></Card>
                <button type="submit" disabled={form.processing || !data.first_name || !data.last_name} className={primary}>Save</button>
            </form>
        </ModuleLayout>
    );
}
