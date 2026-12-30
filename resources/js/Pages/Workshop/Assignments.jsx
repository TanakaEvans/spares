import { router } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import EmptyState from '@/Components/EmptyState';
import EntityLink from '@/Components/EntityLink';
import FindRows from '@/Components/FindRows';
import Select from '@/Components/Select';
import StatusBadge from '@/Components/StatusBadge';
import { ListErrors } from '@/Components/ListCells';
import { Pills, crumbs, navConfig } from '@/Components/Workshop/kit';
import { useCan } from '@/lib/can';
import { place } from '@/lib/local';

const box = 'w-full min-h-10 rounded-lg border border-slate-300 bg-white px-3 text-sm';

/** Every open job with its tasks: who does it, and in which bay. */
export default function Assignments({ jobs, technicians, bays, show }) {
    const { can } = useCan();
    const may = can('workshop.assignments.job');
    const save = (name, id, data) => router.patch(route(name, id), data, { preserveScroll: true });
    const mine = (list, branch) => list.filter((x) => !x.branch_id || x.branch_id === branch);
    const who = (value, branch, onChange, label) => (
        <Select disabled={!may} value={value ?? ''} onChange={(e) => onChange(e.target.value || null)} aria-label={label} className={box}>
            <option value="">Nobody yet</option>
            {mine(technicians, branch).map((t) => <option key={t.id} value={t.id}>{t.name}{t.skill_level ? ` (${t.skill_level})` : ''}</option>)}
        </Select>
    );
    return (
        <ModuleLayout navConfig={navConfig} title="Workshop Assignments" breadcrumbs={crumbs({ label: 'Workshop Assignments' })}>
            <div className="space-y-4">
                <ListErrors />
                <Pills label="Which jobs" items={[['', 'All open jobs'], ['open', 'Without a technician']]} value={show ?? ''} onPick={(v) => router.get(route('workshop.assignments.index'), v ? { show: v } : {}, { preserveScroll: true })} />
                {jobs.length === 0 ? <div className="rounded-xl border border-slate-200 bg-white"><EmptyState title="No open jobs here" /></div> : (
                    <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                        <FindRows rows="tbody"><table className="w-full text-sm">
                            <thead><tr className="text-left"><th className="px-4 py-3">Job and tasks</th><th className="px-4 py-3">Promised</th><th className="w-64 px-4 py-3">Technician</th><th className="w-52 px-4 py-3">Bay</th></tr></thead>
                            {jobs.map((j) => (
                                <tbody key={j.id} className="border-t border-slate-300">
                                    <tr>
                                        <td className="px-4 py-2.5"><EntityLink type="job" id={j.id} label={j.job_number} mono className="font-semibold" /> <EntityLink type="vehicle" id={j.plate_id} label={j.plate} /> <StatusBadge status={j.status} /></td>
                                        <td className="whitespace-nowrap px-4 py-2.5">{j.promised ? new Date(j.promised).toLocaleString(place(), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '—'}</td>
                                        <td className="px-4 py-2.5">{who(j.technician_id, j.branch_id, (v) => save('workshop.assignments.job', j.id, { technician_id: v }), `Technician of ${j.job_number}`)}</td>
                                        <td className="px-4 py-2.5">
                                            <Select disabled={!may} value={j.bay_id ?? ''} onChange={(e) => save('workshop.assignments.job', j.id, { bay_id: e.target.value || null })} aria-label={`Bay of ${j.job_number}`} className={box}>
                                                <option value="">No bay</option>
                                                {mine(bays, j.branch_id).map((b) => <option key={b.id} value={b.id} disabled={!!b.job_id && b.job_id !== j.id}>{b.name}{b.job_id && b.job_id !== j.id ? `, taken by ${b.job_number}` : ''}</option>)}
                                            </Select>
                                        </td>
                                    </tr>
                                    {j.tasks.map((l) => (
                                        <tr key={l.id}>
                                            <td className="py-1.5 pl-10 pr-4 text-slate-800" colSpan={2}>{l.description} <span className="text-slate-600">{l.hours} h</span></td>
                                            <td className="px-4 py-1.5">{who(l.technician_id, j.branch_id, (v) => save('workshop.assignments.task', l.id, { technician_id: v }), `Technician for ${l.description}`)}</td><td />
                                        </tr>
                                    ))}
                                </tbody>
                            ))}
                        </table></FindRows>
                    </div>
                )}
            </div>
        </ModuleLayout>
    );
}
