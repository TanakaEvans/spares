import { place } from '@/lib/local';
import { router } from '@inertiajs/react';
import { useState } from 'react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import DataTable from '@/Components/DataTable';
import navConfig from '@/nav/system-admin';

const time = (iso) => new Date(iso).toLocaleString(place(), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
const WORDS = { asked: 'Asked', allowed: 'Open', refused: 'Refused', ended: 'Ended' };
const quiet = 'min-h-11 rounded-lg border border-slate-300 bg-white px-4 text-base font-medium hover:bg-slate-50';

export default function Support({ visits, longest }) {
    const choices = [1, 4, 24].filter((h) => h <= longest);
    const [hours, setHours] = useState(choices[0] ?? longest);
    const open = visits.find((v) => v.open);
    const asked = visits.filter((v) => v.status === 'asked');
    const send = (data) => router.post(route('my-business.support.allow'), { hours, ...data }, { preserveScroll: true });
    return (
        <ModuleLayout navConfig={navConfig} title="Let SparesPro help" breadcrumbs={[{ label: 'My business', href: '/modules/system-admin' }, { label: 'Let SparesPro help' }]}>
            <div className="space-y-5">
                <section className="rounded-xl border border-slate-200 bg-white p-5">
                    {open ? (
                        <><p className="mb-3 text-lg"><strong>SparesPro may come in until {time(open.until)}.</strong> Everything they do is in Who changed what.</p><button type="button" onClick={() => router.delete(route('my-business.support.stop', open.id), { preserveScroll: true })} className="min-h-11 rounded-lg bg-red-700 px-5 text-base font-semibold text-white">End it now</button></>
                    ) : (
                        <>
                            {asked.map((v) => <p key={v.id} className="mb-3 text-lg"><strong>{v.asked_by} asks to come in:</strong> {v.reason}</p>)}
                            <fieldset className="mb-4"><legend className="mb-2 text-base font-medium">For how long may they come in?</legend><div className="flex gap-2">{choices.map((h) => <button key={h} type="button" aria-pressed={hours === h} onClick={() => setHours(h)} className={`${quiet} aria-pressed:border-orange-700 aria-pressed:text-orange-800`}>{h === 1 ? '1 hour' : `${h} hours`}</button>)}</div></fieldset>
                            <button type="button" onClick={() => send({ visit_id: asked[0]?.id })} className="min-h-11 rounded-lg bg-orange-700 px-5 text-base font-medium text-white hover:bg-orange-800">Let SparesPro in</button>
                            {asked.length > 0 && <button type="button" onClick={() => send({ visit_id: asked[0].id, refuse: true })} className={`${quiet} ml-3`}>No</button>}
                        </>
                    )}
                </section>
                <DataTable rows={visits} emptyTitle="SparesPro has never been in your shop" columns={[
                    { key: 'when', label: 'Date' }, { key: 'status', label: 'Result', render: (v) => WORDS[v.status] ?? v.status }, { key: 'reason', label: 'Why', render: (v) => v.reason ?? 'You invited them' },
                    { key: 'allowed_by', label: 'Decided by' }, { key: 'entered_by', label: 'Who came in', render: (v) => (v.entered_by ? `${v.entered_by}, ${time(v.entered_at)}` : 'Nobody') },
                ]} />
            </div>
        </ModuleLayout>
    );
}
