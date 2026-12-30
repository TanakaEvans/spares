import { Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import EntityLink from '@/Components/EntityLink';
import StatusBadge from '@/Components/StatusBadge';
import { crumbs, navConfig, quiet } from '@/Components/Workshop/kit';
import { place, today } from '@/lib/local';

/** One line for each technician, one column for each day. */
export default function Schedule({ days, technicians, cards, before, after }) {
    const go = (from) => router.get(route('workshop.schedule'), from ? { from } : {}, { preserveScroll: true });
    const free = cards.filter((c) => !technicians.some((t) => t.id === c.who));
    const lines = [...(free.length ? [{ id: 0, name: 'Nobody yet', room: null }] : []), ...technicians];
    const at = (who, day) => (who === 0 ? free : cards.filter((c) => c.who === who)).filter((c) => c.day === day);
    return (
        <ModuleLayout navConfig={navConfig} title="Technician Schedule" breadcrumbs={crumbs({ label: 'Technician Schedule' })}
            actions={<Link href={route('workshop.assignments.index')} className={quiet}>Give out work</Link>}>
            <div className="mb-4 flex flex-wrap items-center gap-2">
                <button type="button" onClick={() => go(before)} className={quiet}><ChevronLeft className="h-5 w-5" />Week before</button>
                <button type="button" onClick={() => go(null)} className={quiet}>This week</button>
                <button type="button" onClick={() => go(after)} className={quiet}>Week after<ChevronRight className="h-5 w-5" /></button>
            </div>
            {lines.length === 0 ? <p className="rounded-xl border border-slate-200 bg-white p-6 text-base text-slate-800">No technicians yet. Add them under Technicians &amp; Skills.</p> : (
                <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white">
                    <table className="w-full min-w-[60rem] table-fixed text-sm">
                        <thead><tr><th className="w-44 px-4 py-3 text-left">Technician</th>
                            {days.map((d) => <th key={d} className={`px-2 py-3 text-left ${d === today() ? 'text-orange-800' : ''}`}>{new Date(`${d}T00:00:00`).toLocaleDateString(place(), { weekday: 'short', day: 'numeric', month: 'short' })}</th>)}</tr></thead>
                        <tbody className="divide-y divide-slate-200">
                            {lines.map((t) => (
                                <tr key={t.id} className="align-top">
                                    <td className="px-4 py-3">{t.id ? <EntityLink type="technician" id={t.id} label={t.name} className="font-semibold" /> : <strong className="font-semibold text-amber-900">{t.name}</strong>}</td>
                                    {days.map((d) => {
                                        const work = at(t.id, d);
                                        const hours = work.reduce((n, c) => n + c.hours, 0);
                                        return (
                                            <td key={d} className="space-y-1.5 px-2 py-3">
                                                {work.length > 0 && <span className={`block text-xs font-medium ${t.room && hours > t.room ? 'text-red-700' : 'text-slate-700'}`}>{Math.round(hours * 10) / 10}{t.room ? ` of ${t.room}` : ''} hours</span>}
                                                {work.map((c) => (
                                                    <span key={`${c.job_id}`} className={`block rounded-lg border p-2 ${c.late ? 'border-red-300 bg-red-50' : 'border-slate-200 bg-slate-50'}`}>
                                                        <EntityLink type="job" id={c.job_id} label={c.plate ?? c.job_number} className="font-semibold" />
                                                        <span className="block text-xs text-slate-700">{c.hours > 0 ? `${c.hours} h` : 'no hours yet'}{c.bay && `, ${c.bay}`}</span>
                                                        <StatusBadge status={c.status} />
                                                    </span>
                                                ))}
                                            </td>
                                        );
                                    })}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            <p className="mt-3 text-base text-slate-700">A job stands on the day it is promised. Late work and work without a promised day stand on today.</p>
        </ModuleLayout>
    );
}
