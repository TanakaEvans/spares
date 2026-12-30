import { Head, Link } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import { crumbs, navConfig } from '@/Components/MyBusiness';
import { useCan } from '@/lib/can';
import { place } from '@/lib/local';

const day = (d) => new Date(`${d}T00:00:00`).toLocaleDateString(place(), { day: 'numeric', month: 'long', year: 'numeric' });

function Row({ label, children, to, action = 'Change' }) {
    const { can } = useCan();
    return (
        <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 py-4 first:pt-0 last:pb-0">
            <div className="min-w-0">
                <dt className="text-base text-slate-700">{label}</dt>
                <dd className="text-lg font-semibold text-slate-900">{children}</dd>
            </div>
            {to && can(to.route) && <Link href={route(to.route, to.params)} className="inline-flex min-h-11 items-center font-medium text-orange-800 underline">{action}</Link>}
        </div>
    );
}

export default function Tax({ registered, country, office, rate, since, next, numbers, without_code, fiscal }) {
    const company = { route: 'admin.company.index' };
    return (
        <ModuleLayout navConfig={navConfig} title={office ? `Tax and ${office}` : 'Tax'} breadcrumbs={crumbs({ label: 'Tax' })}>
            <Head title="Tax" />
            <div className="max-w-3xl space-y-6">
                <section className="rounded-xl border border-slate-200 bg-white p-5">
                    <dl className="divide-y divide-slate-200">
                        <Row label="Country" to={company}>{country ?? 'Not chosen yet'}</Row>
                        <Row label="Registered for VAT" to={{ route: 'admin.business-profile.index' }}>{registered ? 'Yes' : 'No, so no VAT is charged'}</Row>
                        {registered && <Row label="VAT rate">{rate}%{since && <span className="font-normal text-slate-700"> since {day(since)}</span>}</Row>}
                        {registered && next && <Row label="Next change">{next.value}%<span className="font-normal text-slate-700"> from {day(next.from)}. It starts by itself.</span></Row>}
                        {numbers.map((n) => <Row key={n.label} label={n.label} to={company} action={n.value ? 'Change' : 'Fill in'}>{n.value || <span className="text-amber-800">Not filled in</span>}</Row>)}
                    </dl>
                </section>
                {registered && (
                    <section className="rounded-xl border border-slate-200 bg-white p-5">
                        <h2 className="mb-4 text-lg font-semibold text-slate-900">Parts</h2>
                        <dl className="divide-y divide-slate-200">
                            <Row label="Parts without an HS code" to={without_code > 0 ? { route: 'inventory.parts.index', params: { no_code: 1 } } : null} action="Show them">{without_code.toLocaleString(place())}</Row>
                            <Row label="Zero-rated and exempt goods" to={{ route: 'inventory.categories.index' }} action="Part types"><span className="font-normal">Set it once on the part type</span></Row>
                        </dl>
                    </section>
                )}
                {fiscal && (
                    <section className="rounded-xl border border-slate-200 bg-white p-5">
                        <h2 className="mb-4 text-lg font-semibold text-slate-900">Fiscal receipts</h2>
                        <Row label={`Receipts go to ${office} by themselves`} to={fiscal.on ? { route: 'my-business.fiscal' } : { route: 'admin.business-profile.index' }} action={fiscal.on ? (fiscal.branches ? 'Look at it' : 'Connect a branch') : 'Switch it on'}>
                            {fiscal.branches ? `Yes, ${fiscal.branches} branch${fiscal.branches === 1 ? '' : 'es'}` : 'No'}
                        </Row>
                        {!fiscal.branches && <p className="mt-3 text-base text-slate-700">Until a branch is connected and has a first day, go on using your fiscal device.</p>}
                    </section>
                )}
                {registered && <Row label="" to={{ route: 'finance.vat.index' }} action="Go to the VAT return" />}
            </div>
        </ModuleLayout>
    );
}
