import { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/inventory';
import EntityLink from '@/Components/EntityLink';
import FormField from '@/Components/FormField';
import RecordDialog from '@/Components/RecordDialog';
import { Card, quiet } from '@/Components/MoneyPages';
import FindRows from '@/Components/FindRows';

/** Kits that stand on the shelf in a box with their own number. */
export default function KitPacking({ kits }) {
    const [ask, setAsk] = useState(null); // {kit, open}
    const form = useForm({ boxes: 1, open: false });
    const start = (kit, open) => { form.clearErrors(); form.setData({ boxes: 1, open }); setAsk({ kit, open }); };
    return (
        <ModuleLayout navConfig={navConfig} title="Pack kits" breadcrumbs={[{ label: 'Stock', href: route('modules.show', 'inventory') }, { label: 'Pack kits' }]}>
            <Head title="Pack kits" />
            <Card>
                {kits.length === 0 ? <p className="text-slate-700">No kit has a box yet. Open a kit under <Link href={route('sales.kits.index')} className="text-orange-800 underline">Service kits</Link>, press More details, and choose the part number of the box.</p> : (
                    <div className="overflow-x-auto"><FindRows><table className="w-full"><thead><tr><th>Kit</th><th>Box</th><th className="text-right">Boxes on the shelf</th><th className="text-right">Parts for</th><th /></tr></thead>
                        <tbody>{kits.map((k) => (
                            <tr key={k.id}><td className="font-semibold text-slate-900">{k.name}</td><td><EntityLink type="part" id={k.box_id} label={k.box} mono /></td><td className="text-right tabular-nums">{k.boxes}</td>
                                <td className="text-right tabular-nums">{k.can_make > 0 ? k.can_make : `none: ${k.short_part ?? ''}`}</td>
                                <td className="text-right"><span className="inline-flex gap-2"><button type="button" className={quiet} disabled={!k.can_make} title={k.can_make ? undefined : `Not enough ${k.short_part}`} onClick={() => start(k, false)}>Pack</button><button type="button" className={quiet} disabled={k.boxes < 1} title={k.boxes < 1 ? 'No boxes on the shelf' : undefined} onClick={() => start(k, true)}>Open boxes</button></span></td></tr>
                        ))}</tbody></table></FindRows></div>
                )}
            </Card>
            <RecordDialog open={!!ask} onClose={() => setAsk(null)} title={ask?.open ? `Open boxes of ${ask.kit.name}` : `Pack ${ask?.kit.name}`} submitLabel={ask?.open ? 'Open' : 'Pack'} processing={form.processing}
                description={ask?.open ? 'The parts go back on the shelf.' : 'The parts leave the shelf and the boxes come on it.'}
                onSubmit={() => form.post(route('inventory.kit-packing.store', ask.kit.id), { preserveScroll: true, onSuccess: () => setAsk(null) })}>
                <FormField label="How many boxes" htmlFor="kp-boxes" error={form.errors.boxes}><input id="kp-boxes" type="number" min="1" step="1" max={ask?.open ? ask.kit.boxes : undefined} value={form.data.boxes} onChange={(e) => form.setData('boxes', e.target.value)} /></FormField>
            </RecordDialog>
        </ModuleLayout>
    );
}
