import { Head, Link } from '@inertiajs/react';
import { PowerOff } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/system-admin';
import { useCan } from '@/lib/can';

export default function SwitchedOff({ label }) {
    const { can } = useCan();
    return (
        <ModuleLayout navConfig={navConfig} title="This is switched off" breadcrumbs={[]}>
            <Head title="This is switched off" />
            <div className="max-w-xl rounded-xl border border-slate-200 bg-white p-8">
                <PowerOff className="mb-4 h-10 w-10 text-slate-400" />
                <p className="text-lg text-slate-800">Your business does not use this part of SparesPro.</p>
                <p className="mt-2 text-base text-slate-600">The switch is called “{label}”. Nothing was deleted: everything comes back when it is switched on.</p>
                <div className="mt-6 flex flex-wrap gap-3">
                    {can('admin.business-profile.index') && (
                        <Link href={route('admin.business-profile.index')} className="inline-flex min-h-11 items-center rounded-lg bg-orange-700 px-5 text-base font-medium text-white hover:bg-orange-800">Open What we do</Link>
                    )}
                    <button type="button" onClick={() => window.history.back()} className="min-h-11 rounded-lg border border-slate-300 px-5 text-base font-medium text-slate-700 hover:bg-slate-50">Go back</button>
                </div>
            </div>
        </ModuleLayout>
    );
}
