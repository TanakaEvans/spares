import { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/purchasing';
import EntityLink from '@/Components/EntityLink';
import FormField from '@/Components/FormField';
import MoneyDisplay from '@/Components/MoneyDisplay';
import RecordDialog from '@/Components/RecordDialog';
import { Card, day, Pills, quiet } from '@/Components/MoneyPages';
import FindRows from '@/Components/FindRows';
import { useCan } from '@/lib/can';

/** What customers asked for and we could not sell: the shopping list the shelves cannot show. */
export default function AskedFor({ parts, words, days }) {
    const { can } = useCan();
    const [stock, setStock] = useState(null);
    const form = useForm({ lowest: 1 });
    return (
        <ModuleLayout navConfig={navConfig} title="What customers asked for" breadcrumbs={[{ label: 'Buy', href: route('modules.show', 'purchasing') }, { label: 'What customers asked for' }]}>
            <Head title="What customers asked for" />
            <div className="space-y-5">
                <Pills label="How far back" value={String(days)} items={[['30', 'Last month'], ['90', 'Last 3 months'], ['365', 'Last year']]} onPick={(d) => router.get(route('inventory.asked-for.index'), { days: d }, { preserveState: true })} />
                <Card title="Parts we know, but could not sell">
                    {parts.length === 0 ? <p className="text-slate-700">Nothing written down. At the counter, press We could not help when a customer leaves without the part.</p> : (
                        <div className="overflow-x-auto"><FindRows><table className="w-full"><thead><tr><th>Part</th><th className="text-right">Asked</th><th className="text-right">How many</th><th className="text-right">Sales missed</th><th>Last time</th><th /></tr></thead>
                            <tbody>{parts.map((p) => (
                                <tr key={p.part_id}><td><EntityLink type="part" id={p.part_id} label={p.part_number} mono className="font-semibold" /><span className="block text-sm text-slate-600">{p.description}</span></td>
                                    <td className="text-right tabular-nums">{p.times}×</td><td className="text-right tabular-nums">{p.qty}</td><td className="text-right tabular-nums"><MoneyDisplay amount={p.worth} /></td><td>{day(p.last_at)}</td>
                                    <td className="text-right">{can('inventory.asked-for.stock') && <button type="button" className={quiet} onClick={() => { form.setData('lowest', Math.max(1, Math.ceil(p.qty / 2))); setStock(p); }}>Start stocking this</button>}</td></tr>
                            ))}</tbody></table></FindRows></div>
                    )}
                </Card>
                <Card title="Words that found nothing">
                    {words.length === 0 ? <p className="text-slate-700">Every search found something.</p> : (
                        <div className="overflow-x-auto"><FindRows><table className="w-full"><thead><tr><th>They typed</th><th className="text-right">Times</th><th>Car</th><th>Last time</th><th /></tr></thead>
                            <tbody>{words.map((w) => (
                                <tr key={w.words}><td className="font-medium text-slate-900">{w.words}</td><td className="text-right tabular-nums">{w.times}×</td><td>{w.vehicle ?? '—'}</td><td>{day(w.last_at)}</td>
                                    <td className="text-right">{can('inventory.parts.create') && <Link href={route('inventory.parts.create')} className={quiet}>Add the part</Link>}</td></tr>
                            ))}</tbody></table></FindRows></div>
                    )}
                </Card>
            </div>
            <RecordDialog open={!!stock} onClose={() => setStock(null)} title="Start stocking this" submitLabel="Watch this part" processing={form.processing}
                onSubmit={() => form.post(route('inventory.asked-for.stock', stock.part_id), { preserveScroll: true, onSuccess: () => setStock(null) })}>
                {stock && <p><span className="font-mono font-semibold">{stock.part_number}</span> {stock.description}</p>}
                <FormField label="Order more when we have this many or fewer" htmlFor="af-lowest" error={form.errors.lowest}><input id="af-lowest" type="number" min="1" value={form.data.lowest} onChange={(e) => form.setData('lowest', e.target.value)} /></FormField>
            </RecordDialog>
        </ModuleLayout>
    );
}
