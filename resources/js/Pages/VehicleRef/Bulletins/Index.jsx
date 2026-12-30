import { Head, Link, useForm } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/inventory';
import EntityLink from '@/Components/EntityLink';
import ListToolbar from '@/Components/ListToolbar';
import StatusBadge from '@/Components/StatusBadge';
import Select from '@/Components/Select';
import { useListFilter } from '@/lib/listFilters';

export default function BulletinsIndex({ bulletins, makes, filters = {} }) {
    const { data, setData, post, processing, reset } = useForm({ title: '', make_id: '', category: 'service_note', body: '' });
    const filter = useListFilter('vehicle-ref.bulletins.index', filters);
    const input = 'w-full rounded-lg border border-slate-300 px-3 py-2 text-sm';
    const badge = { fitment_warning: 'variance_review', recall: 'rejected', service_note: 'submitted' };
    return (
        <ModuleLayout navConfig={navConfig} title="Technical Bulletins" breadcrumbs={[{ label: 'Cars', href: route('modules.show', 'vehicle-reference') }, { label: 'Technical Bulletins' }]}>
            <Head title="Technical Bulletins" />
            <ListToolbar
                filters={filters}
                onFilter={filter}
                searchPlaceholder="Title, body or category…"
                searchClass="w-64"
                dateRange
            >
                <Select aria-label="Category" value={filters.category ?? ''} onChange={(e) => filter({ category: e.target.value })} className="rounded-lg border border-slate-300 px-3 py-2 text-sm">
                    <option value="">All categories</option>
                    <option value="service_note">Service note</option>
                    <option value="fitment_warning">Fitting warning</option>
                    <option value="recall">Recall</option>
                </Select>
            </ListToolbar>
            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 max-w-5xl mt-4">
                <div className="lg:col-span-2 space-y-3">
                    {bulletins.data.length === 0 ? (
                        <div className="rounded-xl border border-slate-100 bg-white py-10 text-center text-sm text-slate-600"><AlertTriangle className="w-8 h-8 mx-auto mb-2 text-slate-500" />No bulletins published.</div>
                    ) : bulletins.data.map((b) => (
                        <div key={b.id} className="rounded-xl border border-slate-100 bg-white p-4">
                            <div className="flex items-center justify-between">
                                <h3 className="text-base font-semibold text-slate-900">{b.title}</h3>
                                <StatusBadge status={badge[b.category] ?? 'submitted'} label={b.category.replace('_', ' ')} />
                            </div>
                            <div className="text-xs text-slate-600 mt-0.5">
                                {b.make_id ? <EntityLink type="make" id={b.make_id} label={b.make} params={{ make_id: b.make_id }} muted /> : 'All makes'} · {b.at}
                            </div>
                            <p className="text-sm text-slate-600 mt-2 whitespace-pre-line">{b.body}</p>
                        </div>
                    ))}
                    {bulletins.last_page > 1 && (
                        <div className="flex items-center justify-between rounded-xl border border-slate-100 bg-white px-4 py-3 text-sm text-slate-500">
                            <span>{bulletins.from}–{bulletins.to} of {bulletins.total}</span>
                            <div className="flex gap-1">
                                {bulletins.links.map((link, i) => link.url ? (
                                    <Link key={i} href={link.url} preserveState preserveScroll
                                        className={`px-2.5 py-1 rounded-md ${link.active ? 'bg-orange-700 text-white font-semibold' : 'hover:bg-slate-100 text-slate-600'}`}
                                        dangerouslySetInnerHTML={{ __html: link.label }} />
                                ) : <span key={i} className="px-2.5 py-1 text-slate-500" dangerouslySetInnerHTML={{ __html: link.label }} />)}
                            </div>
                        </div>
                    )}
                </div>
                <form onSubmit={(e) => { e.preventDefault(); post(route('vehicle-ref.bulletins.store'), { onSuccess: () => reset() }); }} className="rounded-xl border border-slate-100 bg-white p-5 space-y-3 h-fit">
                    <h2 className="text-base font-semibold text-slate-900">New bulletin</h2>
                    <input value={data.title} onChange={(e) => setData('title', e.target.value)} placeholder="Title" className={input} />
                    <Select value={data.make_id} onChange={(e) => setData('make_id', e.target.value)} className={input}><option value="">All makes</option>{makes.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</Select>
                    <Select value={data.category} onChange={(e) => setData('category', e.target.value)} className={input}><option value="service_note">Service note</option><option value="fitment_warning">Fitting warning</option><option value="recall">Recall</option></Select>
                    <textarea value={data.body} onChange={(e) => setData('body', e.target.value)} rows={4} placeholder="Details…" className={input} />
                    <button type="submit" disabled={processing || !data.title || !data.body} className="rounded-lg bg-orange-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-orange-800 disabled:opacity-40">Publish</button>
                </form>
            </div>
        </ModuleLayout>
    );
}
