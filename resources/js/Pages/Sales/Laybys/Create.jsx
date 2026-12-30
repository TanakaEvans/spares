import { Head } from '@inertiajs/react';
import MoneyDisplay from '@/Components/MoneyDisplay';
import DocumentBuilder from '@/Components/Sales/DocumentBuilder';

export default function LaybyCreate({ walkIn, vatRate, leastPct, old }) {
    const title = old ? `Goods of ${old.number}` : 'New lay-by';
    return (
        <>
            <Head title={title} />
            <DocumentBuilder
                key={old?.id ?? 'new'}
                walkIn={walkIn}
                vatRate={vatRate}
                layby={{ leastPct, old }}
                prefill={old ? { customer: old.customer } : null}
                title={title}
                breadcrumbs={[
                    { label: 'Sell', href: route('modules.show', 'sales') },
                    { label: 'Lay-bys', href: route('sales.laybys.index') },
                    { label: title },
                ]}
                submitTo={old ? route('sales.laybys.goods', old.id) : route('sales.laybys.store')}
                draftKey={old ? `sales.layby.goods.${old.id}` : 'sales.layby.draft'}
                submitLabel={old ? 'Keep these goods aside' : 'Take the deposit'}
                emptyHint="Add the goods the customer wants to pay off."
                sideNote={<p className="text-sm text-slate-700">{old
                    ? <>The customer still pays the agreed <MoneyDisplay amount={old.total} />, whatever the prices are today.</>
                    : 'The goods are kept aside at these prices until all of it is paid.'}</p>}
            />
        </>
    );
}
