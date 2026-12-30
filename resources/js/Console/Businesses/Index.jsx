import { Link, router } from '@inertiajs/react';
import SearchInput from '@/Components/SearchInput';
import { Action, Badge, Card, Layout, STATUS, Table, input, useMay } from '../kit';

const SHOW = [['', 'All'], ['trial', 'Trial'], ['active', 'Active'], ['behind', 'Behind'], ['quiet', 'Gone quiet'], ['red', 'Red check'], ['closed', 'Closed'], ['private', 'No plan']];

export default function Index({ businesses, filters, plans, countries }) {
    const may = useMay();
    const go = (more) => router.get(route('businesses.index'), { ...filters, ...more }, { preserveState: true, replace: true });
    return (
        <Layout title="Businesses" actions={may('businesses.store') && (
            <Action primary label="New business" text="Makes the shop now and starts the trial. You get a link for the owner." url={route('businesses.store')} fields={[
                { name: 'name', label: 'Business name', required: true }, { name: 'slug', label: 'Web address (first part)', required: true }, { name: 'owner_name', label: 'Owner', required: true },
                { name: 'owner_email', label: 'Owner’s email', type: 'email', required: true }, { name: 'country', label: 'Country', type: 'select', options: Object.entries(countries), required: true }, { name: 'phone', label: 'Phone' }, { name: 'city', label: 'Town' }, { name: 'plan_id', label: 'Plan', type: 'select', options: plans.map((p) => [p.id, p.name]), required: true },
            ]} />
        )}>
            <div className="mb-4 flex flex-wrap items-center gap-2">
                <SearchInput value={filters.q} onSearch={(q) => go({ q })} placeholder="Name, address or email" className="w-80 max-w-full" />
                {SHOW.map(([k, l]) => <button key={k} type="button" aria-pressed={filters.show === k} onClick={() => go({ show: k })} className="min-h-10 rounded-full border border-slate-300 bg-white px-4 text-slate-800 aria-pressed:border-orange-700 aria-pressed:bg-orange-700 aria-pressed:text-white">{l}</button>)}
            </div>
            <Card><Table head={['Business', 'Plan', 'Status', 'Last worked', 'Check', 'Version']} empty="No business matches." rows={businesses.map((b) => [
                <><Link href={route('businesses.show', b.id)} className="font-medium text-orange-800 underline">{b.name}</Link><span className="block text-sm text-slate-600">{b.address}</span></>,
                <>{b.plan ?? 'None'}{b.partner && <span className="block text-sm text-slate-600">{b.partner}</span>}</>,
                <><Badge status={b.status} />{b.trial_ends_on && <span className="block text-sm text-slate-600">until {b.trial_ends_on}</span>}</>,
                <span className={b.quiet ? 'font-medium text-red-700' : ''}>{b.last_active ?? 'Not yet'}</span>, <Badge status={b.health} />, b.release,
            ])} /></Card>
        </Layout>
    );
}
