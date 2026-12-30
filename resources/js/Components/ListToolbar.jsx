import { Download } from 'lucide-react';
import SearchInput from '@/Components/SearchInput';

/**
 * The standard list-toolbar: search, optional date range, optional export
 * (Excel/CSV/PDF via the matching `*.export` route which honours the same filters),
 * plus a `children` slot for the screen's own filters (status pills, selects).
 *
 * `filters` + `onFilter` come from `useListFilter` — the URL stays the source
 * of truth, so every export and pagination link inherits the active filters.
 */
export default function ListToolbar({
    filters,
    onFilter,
    searchPlaceholder = 'Search…',
    searchClass = 'w-72',
    dateRange = false,
    exportRoute,
    exportFilename,
    children,
}) {
    const exportUrl = exportRoute
        ? (format) => route(exportRoute, { ...Object.fromEntries(Object.entries(filters).filter(([, v]) => v)), format })
        : null;

    return (
        <div className="flex flex-wrap items-center gap-3">
            <SearchInput
                id="list-search"
                value={filters.search ?? ''}
                onSearch={(s) => onFilter({ search: s })}
                placeholder={searchPlaceholder}
                className={`max-w-full min-w-80 ${searchClass}`}
            />

            {dateRange && (
                <div data-box className="flex min-h-[2.625rem] items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3">
                    <input
                        type="date"
                        aria-label="From date"
                        value={filters.date_from ?? ''}
                        onChange={(e) => onFilter({ date_from: e.target.value })}
                        className="min-h-0 border-0 bg-transparent p-1 text-sm text-slate-900 outline-none"
                    />
                    <span className="text-sm text-slate-600">to</span>
                    <input
                        type="date"
                        aria-label="To date"
                        value={filters.date_to ?? ''}
                        onChange={(e) => onFilter({ date_to: e.target.value })}
                        className="min-h-0 border-0 bg-transparent p-1 text-sm text-slate-900 outline-none"
                    />
                    {(filters.date_from || filters.date_to) && (
                        <button
                            type="button"
                            onClick={() => onFilter({ date_from: '', date_to: '' })}
                            aria-label="Clear dates"
                            className="ml-1 rounded p-1.5 text-sm font-medium text-slate-600 hover:bg-slate-100 hover:text-slate-900"
                        >
                            ✕
                        </button>
                    )}
                </div>
            )}

            {children}

            {exportRoute && (
                <div className="ml-auto flex items-center gap-1.5" title={`Download the filtered list${exportFilename ? ` (${exportFilename})` : ''}`}>
                    <Download className="w-4 h-4 text-slate-600" />
                    <a href={exportUrl('xlsx')} className="inline-flex min-h-[2.625rem] items-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-medium text-slate-800 hover:bg-slate-50">
                        Excel
                    </a>
                    <a href={exportUrl('csv')} className="inline-flex min-h-[2.625rem] items-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-medium text-slate-800 hover:bg-slate-50">
                        CSV
                    </a>
                    <a href={exportUrl('pdf')} className="inline-flex min-h-[2.625rem] items-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-medium text-slate-800 hover:bg-slate-50">
                        PDF
                    </a>
                </div>
            )}
        </div>
    );
}
