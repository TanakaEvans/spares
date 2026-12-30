import { useState } from 'react';
import { Head, useForm } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/workshop';
import CustomerSearch from '@/Components/CustomerSearch';
import MoreFields from '@/Components/MoreFields';
import FormField from '@/Components/FormField';
import DiscField from '@/Components/Workshop/LicenceDisc';
import CarFields from '@/Components/Workshop/CarFields';

export default function VehicleCreate({ makes, customer: owner }) {
    const { data, setData, post, processing, errors } = useForm({
        customer_id: owner?.id ?? '',
        registration: '', vin: '', make_id: '', model_id: '', year: '', engine_code: '', colour: '', licence_expiry: '',
    });
    const [customer, setCustomer] = useState(owner);

    const input = 'w-full rounded-lg border border-slate-300 px-3 py-2 text-sm';

    return (
        <ModuleLayout
            navConfig={navConfig}
            title="Add a car"
            breadcrumbs={[
                { label: 'Workshop', href: route('modules.show', 'workshop') },
                { label: 'Cars', href: route('workshop.vehicles.index') },
                { label: 'Add a car' },
            ]}
        >
            <Head title="Add a car" />

            <form onSubmit={(e) => { e.preventDefault(); post(route('workshop.vehicles.store')); }} className="max-w-2xl space-y-6">
                <div className="rounded-xl border border-slate-100 bg-white p-5">
                    <FormField label="Owner" required error={errors.customer_id}>
                        <CustomerSearch value={customer} onChange={(c) => { setCustomer(c); setData('customer_id', c?.id ?? ''); }} />
                    </FormField>
                </div>

                <DiscField onCar={(car) => setData((d) => ({ ...d, ...car }))} />

                <div className="rounded-xl border border-slate-100 bg-white p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <FormField label="Number plate" htmlFor="v-reg" required error={errors.registration}>
                        <input id="v-reg" value={data.registration} onChange={(e) => setData('registration', e.target.value.toUpperCase())} className={input} />
                    </FormField>
                    <CarFields data={data} set={(k, v) => setData((d) => ({ ...d, [k]: v }))} errors={errors} makes={makes} />
                    <FormField label="Year" htmlFor="v-year" error={errors.year}>
                        <input id="v-year" type="number" min="1950" max={new Date().getFullYear() + 1} value={data.year} onChange={(e) => setData('year', e.target.value)} className={input} />
                    </FormField>
                </div>

                <MoreFields hint="VIN, engine code, colour, licence disc" errors={errors} fields={['vin', 'engine_code', 'colour', 'licence_expiry']}>
                    <FormField label="VIN" htmlFor="v-vin" error={errors.vin} help="17 characters if entered.">
                        <input id="v-vin" value={data.vin} onChange={(e) => setData('vin', e.target.value.toUpperCase())} maxLength={17} className={input} />
                    </FormField>
                    <FormField label="Engine code" htmlFor="v-engine" error={errors.engine_code}>
                        <input id="v-engine" value={data.engine_code} onChange={(e) => setData('engine_code', e.target.value)} className={input} />
                    </FormField>
                    <FormField label="Colour" htmlFor="v-colour" error={errors.colour}>
                        <input id="v-colour" value={data.colour} onChange={(e) => setData('colour', e.target.value)} className={input} />
                    </FormField>
                    <FormField label="Licence disc runs out on" htmlFor="v-disc" error={errors.licence_expiry}>
                        <input id="v-disc" type="date" value={data.licence_expiry} onChange={(e) => setData('licence_expiry', e.target.value)} className={input} />
                    </FormField>
                </MoreFields>

                <div className="flex justify-end gap-3">
                    <button type="button" onClick={() => window.history.back()} className="rounded-lg px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100">Cancel</button>
                    <button type="submit" disabled={processing || !data.customer_id || !data.registration} className="rounded-lg bg-orange-700 px-5 py-2.5 text-sm font-medium text-white hover:bg-orange-800 disabled:opacity-40 disabled:cursor-not-allowed">
                        {processing ? 'Saving…' : 'Save car'}
                    </button>
                </div>
            </form>
        </ModuleLayout>
    );
}
