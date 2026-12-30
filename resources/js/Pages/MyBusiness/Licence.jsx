import { place } from '@/lib/local';
import { useForm } from '@inertiajs/react';
import { BadgeCheck, TriangleAlert } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import { Card, primary } from '@/Components/MyBusiness';
import navConfig from '@/nav/system-admin';

const day = (d) => new Date(`${d}T12:00:00`).toLocaleDateString(place(), { day: 'numeric', month: 'long', year: 'numeric' });

export default function Licence({ licence }) {
    const { data, setData, post, processing, errors, reset } = useForm({ file: null });
    const good = licence?.status === 'active';
    return (
        <ModuleLayout navConfig={navConfig} title="Licence" breadcrumbs={[{ label: 'My business', href: '/modules/system-admin' }, { label: 'Licence' }]}>
            <div className="max-w-2xl space-y-5">
                <Card title="Your licence">
                    {!licence ? <p className="text-base text-slate-700">No licence is loaded yet. Everything works. Ask SparesPro for your licence file.</p>
                        : <p className="flex items-start gap-3 text-base text-slate-800">{good ? <BadgeCheck className="h-6 w-6 shrink-0 text-green-700" /> : <TriangleAlert className="h-6 w-6 shrink-0 text-amber-700" />}<span><strong>{licence.business}</strong>, {licence.plan}<br />{good ? 'Good until' : 'Ended on'} {day(licence.until)}. You can always sell, read and print.</span></p>}
                </Card>
                <Card title="Load a new licence">
                    <form className="flex flex-wrap items-center gap-3" onSubmit={(e) => { e.preventDefault(); post(route('my-business.licence.store'), { preserveScroll: true, onSuccess: () => reset() }); }}>
                        <input type="file" accept=".json" aria-label="Licence file" onChange={(e) => setData('file', e.target.files[0])} />
                        <button disabled={processing || !data.file} className={primary}>Load it</button>
                    </form>
                    {errors.file && <p role="alert" className="mt-2 text-base text-red-700">{errors.file}</p>}
                </Card>
            </div>
        </ModuleLayout>
    );
}
