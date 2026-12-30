import { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Camera, Check } from 'lucide-react';
import EntityLink from '@/Components/EntityLink';
import RecordDialog from '@/Components/RecordDialog';
import { Card, Field, input, quiet } from '@/Components/Workshop/kit';
import { useCan } from '@/lib/can';
import { place } from '@/lib/local';

/** What the mechanics found, and photos of the car. Things that wait for the office come first. */
export default function JobNotes({ notes, job, editable }) {
    const { can } = useCan();
    const [adding, setAdding] = useState(false);
    const form = useForm({ stage: ['open', 'allocated', 'estimate_sent', 'approved'].includes(job.status) ? 'checkin' : 'work', text: '', photo: null });
    const may = editable && can('workshop.notes.store');
    if (notes.length === 0 && !may) return null;
    const close = () => { setAdding(false); form.reset(); form.clearErrors(); };
    return (
        <Card title="Photos and notes">
            <ul className="divide-y divide-slate-200">
                {[...notes].sort((a, b) => b.open - a.open).map((n) => (
                    <li key={n.id} className={`flex flex-wrap items-start gap-4 py-3 text-base text-slate-900 ${n.open ? 'rounded-lg bg-amber-50 px-3' : ''}`}>
                        {n.photo && <a href={n.photo} target="_blank" rel="noreferrer"><img src={n.photo} alt={n.text ?? 'Photo of the car'} loading="lazy" className="h-24 w-32 rounded-lg border border-slate-300 object-cover" /></a>}
                        <div className="min-w-0 flex-1 basis-52">
                            {n.open && <p className="font-semibold text-amber-900">The mechanic found this</p>}
                            {n.text && <p className="whitespace-pre-line">{n.text}</p>}
                            <p className="text-sm text-slate-700">{n.by_id ? <EntityLink type="technician" id={n.by_id} label={n.by} /> : n.by} · {new Date(n.at).toLocaleString(place(), { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })}</p>
                        </div>
                        {n.open && can('workshop.notes.handled') && <button type="button" onClick={() => router.post(route('workshop.notes.handled', n.id), {}, { preserveScroll: true })} className={quiet}><Check className="h-5 w-5" />Done</button>}
                    </li>
                ))}
            </ul>
            {may && <button type="button" onClick={() => setAdding(true)} className={`${quiet} mt-3`}><Camera className="h-5 w-5" />Add a photo or a note</button>}
            <RecordDialog open={adding} onClose={close} title="Add a photo or a note" submitLabel="Save" processing={form.processing} dirty={form.isDirty} submitDisabled={!form.data.photo && !form.data.text.trim()}
                onSubmit={() => form.post(route('workshop.notes.store', job.id), { preserveScroll: true, forceFormData: true, onSuccess: close })}>
                <Field label="Photo" error={form.errors.photo}><input type="file" accept="image/*" capture="environment" onChange={(e) => form.setData('photo', e.target.files[0] ?? null)} className="block w-full text-base" /></Field>
                <Field label="Words" error={form.errors.text}><textarea rows={3} maxLength={1000} value={form.data.text} onChange={(e) => form.setData('text', e.target.value)} className={`${input} py-2`} /></Field>
            </RecordDialog>
        </Card>
    );
}
