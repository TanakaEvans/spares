import { place } from '@/lib/local';
import { Download } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import { Card, crumbs, navConfig, primary } from '@/Components/MyBusiness';

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

export default function Data({ lists, before }) {
    return (
        <ModuleLayout navConfig={navConfig} title="My data" breadcrumbs={crumbs({ label: 'My data' })}>
            <div className="max-w-3xl space-y-5">
                <Card title="Download everything">
                    <p className="mb-4 text-base text-slate-700">All your records in one file: {lists} lists you can open with Excel, and your logo. Parts, stock, customers, suppliers, invoices, jobs and the books. Passwords are left out.</p>
                    {/* A plain form, because the answer is a file and not a page. */}
                    <form method="post" action={route('my-business.data.download')}><input type="hidden" name="_token" value={csrf()} />
                        <button type="submit" className={primary}><Download className="h-5 w-5" /> Download everything</button></form>
                    <p className="mt-3 text-base text-slate-600">It can take a minute. Keep the file safe: it holds everything about your customers.</p>
                </Card>
                {before.length > 0 && <Card title="Downloaded before"><ul className="space-y-1 text-base">{before.map((b) => <li key={b.id}>{new Date(b.when).toLocaleString(place(), { dateStyle: 'medium', timeStyle: 'short' })}, by {b.by}</li>)}</ul></Card>}
                <Card title="When a customer asks you to remove their details"><p className="text-base text-slate-700">Open that customer and press <strong>Remove their details</strong>. Phone, address and notes go. If the law wants an invoice kept, the name stays on it.</p></Card>
            </div>
        </ModuleLayout>
    );
}
