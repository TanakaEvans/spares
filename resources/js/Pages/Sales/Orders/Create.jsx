import { Head } from '@inertiajs/react';
import { PackageCheck } from 'lucide-react';
import DocumentBuilder from '@/Components/Sales/DocumentBuilder';

export default function OrderCreate({ walkIn, vatRate, depositPct, prefill }) {
    return (
        <>
            <Head title="New customer order" />
            <DocumentBuilder
                walkIn={walkIn}
                vatRate={vatRate}
                prefill={prefill}
                special={depositPct === null ? null : { depositPct }}
                title="New customer order"
                breadcrumbs={[
                    { label: 'Sell', href: route('modules.show', 'sales') },
                    { label: 'Customer orders', href: route('sales.orders.index') },
                    { label: 'New Order' },
                ]}
                submitTo={route('sales.orders.store')}
                draftKey="sales.order.draft"
                submitLabel="Save order"
                emptyHint='Enter a phoned-in or counter order — the lines are confirmed and stock is reserved on save.'
                sideNote={
                    <div className="flex items-center gap-2 text-xs text-slate-500">
                        <PackageCheck className="h-3.5 w-3.5" />
                        Saving <strong className="text-slate-700">confirms</strong> the order and reserves every line&apos;s stock at this branch.
                    </div>
                }
            />
        </>
    );
}
