import { Link } from '@inertiajs/react';
import { CarFront } from 'lucide-react';
import { useCan } from '@/lib/can';

/**
 * What a typed VIN, number plate or engine number was read as (App\Services\CarNumbers), above the parts it found.
 * When the number does not tell the model, the person chooses it: `onSearch` gets the words to search for.
 */
export default function NumberRead({ read, onSearch }) {
    const { can } = useCan();
    if (!read) return null;
    return (
        <div role="status" className={`border-b px-4 py-2.5 text-sm text-slate-900 ${read.sure ? 'border-sky-200 bg-sky-50' : 'border-amber-300 bg-amber-50'}`}>
            <p className="flex items-start gap-2">
                <CarFront className="mt-0.5 h-4 w-4 shrink-0" />
                <span>
                    <strong className="font-semibold">{read.kind}:</strong> {read.says}{' '}
                    {read.car && can('workshop.vehicles.show') && <Link href={route('workshop.vehicles.show', read.car.id)} className="font-medium text-orange-800 underline underline-offset-2">Open the car</Link>}
                </span>
            </p>
            {read.models?.length > 0 && (
                <div className="mt-2 flex flex-wrap gap-1.5">
                    {read.models.map((m) => (
                        <button key={m.name} type="button" onClick={() => onSearch(m.search)} className="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-800 hover:border-orange-400 hover:text-orange-800">{m.name}</button>
                    ))}
                </div>
            )}
        </div>
    );
}
