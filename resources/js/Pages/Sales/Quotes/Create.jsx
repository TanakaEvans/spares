import { today } from '@/lib/local';
import { Head } from '@inertiajs/react';
import { CalendarClock } from 'lucide-react';
import DocumentBuilder from '@/Components/Sales/DocumentBuilder';

export default function QuoteCreate({ walkIn, vatRate, expiryDays }) {
    const validUntil = today(Number(expiryDays));

    return (
        <>
            <Head title="New quote" />
            <DocumentBuilder
                walkIn={walkIn}
                vatRate={vatRate}
                title="New quote"
                breadcrumbs={[
                    { label: 'Sell', href: route('modules.show', 'sales') },
                    { label: 'Quotes', href: route('sales.quotes.index') },
                    { label: 'New Quote' },
                ]}
                submitTo={route('sales.quotes.store')}
                draftKey="sales.quote.draft"
                submitLabel="Save quote"
                emptyHint='Search above to add parts — try the car and part ("corolla water pump") or 3*CODE for multiples.'
                sideNote={
                    <div className="flex items-center gap-2 text-xs text-slate-500">
                        <CalendarClock className="h-3.5 w-3.5" />
                        Valid {expiryDays} days — quoted prices hold until <strong className="text-slate-700">{validUntil}</strong>
                    </div>
                }
            />
        </>
    );
}
