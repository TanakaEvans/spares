import { useState } from 'react';
import { Head, useForm } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/workshop';
import CarPicker from '@/Components/CarPicker';
import FormField from '@/Components/FormField';
import MoreFields from '@/Components/MoreFields';
import UnsavedChanges from '@/Components/UnsavedChanges';
import Select from '@/Components/Select';

// New job card (Module 4.1): which car, what is wrong. Everything else is optional.
export default function JobCreate({ branches, makes, vehicle: chosen }) {
    const { data, setData, post, processing, errors, isDirty } = useForm({
        branch_id: branches[0]?.id ?? '',
        vehicle_id: chosen?.id ?? '',
        customer_id: chosen?.customer_id ?? '',
        reported_fault: '',
        odometer_in: '',
        odometer_reason: '',
        promised_at: '',
    });
    const [vehicle, setVehicle] = useState(chosen);
    const input = 'w-full rounded-lg border border-slate-300 px-3 py-2 text-sm';

    function pick(v) {
        setVehicle(v);
        setData((d) => ({ ...d, vehicle_id: v?.id ?? '', customer_id: v?.customer_id ?? '' }));
    }

    return (
        <ModuleLayout navConfig={navConfig} title="New job card"
            breadcrumbs={[
                { label: 'Workshop', href: route('modules.show', 'workshop') },
                { label: 'Job cards', href: route('workshop.jobs.index') },
                { label: 'New job card' },
            ]}>
            <Head title="New job card" />
            <UnsavedChanges when={isDirty && !processing} />

            <form onSubmit={(e) => { e.preventDefault(); post(route('workshop.jobs.store')); }} className="max-w-2xl space-y-5">
                <div className="space-y-5 rounded-xl border border-slate-200 bg-white p-6">
                    <FormField label="Which car?" required error={errors.vehicle_id}>
                        <CarPicker value={vehicle} onChange={pick} makes={makes} />
                    </FormField>
                    <FormField label="What is wrong with it?" htmlFor="j-fault" error={errors.reported_fault}>
                        <textarea id="j-fault" rows={3} value={data.reported_fault} onChange={(e) => setData('reported_fault', e.target.value)} className={input} placeholder="What the customer told you" />
                    </FormField>
                    <FormField label="Kilometres on the clock" htmlFor="j-odo" error={errors.odometer_in}>
                        <input id="j-odo" type="number" min="0" value={data.odometer_in} onChange={(e) => setData('odometer_in', e.target.value)} className={input} />
                    </FormField>
                    {errors.odometer_in && (
                        <FormField label="Why is it lower now?" htmlFor="j-why"><input id="j-why" maxLength={255} value={data.odometer_reason} onChange={(e) => setData('odometer_reason', e.target.value)} className={input} placeholder="New clock fitted" /></FormField>
                    )}
                    <FormField label="When will it be ready?" htmlFor="j-promised" error={errors.promised_at}>
                        <input id="j-promised" type="datetime-local" value={data.promised_at} onChange={(e) => setData('promised_at', e.target.value)} className={input} />
                    </FormField>
                </div>

                <MoreFields hint="Branch" errors={errors} fields={['branch_id']}>
                    <FormField label="Branch" htmlFor="j-branch" required error={errors.branch_id}>
                        <Select id="j-branch" value={data.branch_id} onChange={(e) => setData('branch_id', e.target.value)} className={input}>
                            {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                        </Select>
                    </FormField>
                </MoreFields>

                <div className="flex justify-end gap-3">
                    <button type="button" onClick={() => window.history.back()} className="rounded-lg px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100">Cancel</button>
                    <button type="submit" disabled={processing || !vehicle} title={vehicle ? undefined : 'Choose or add the car first'}
                        className="min-h-12 rounded-lg bg-orange-700 px-6 py-3 text-base font-medium text-white hover:bg-orange-800 disabled:opacity-40">
                        {processing ? 'Saving…' : 'Open job card'}
                    </button>
                </div>
            </form>
        </ModuleLayout>
    );
}
