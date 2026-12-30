import { Fragment } from 'react';
import { Link, router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';
import EmptyState from '@/Components/EmptyState';
import FindRows from '@/Components/FindRows';
import { nextSort } from '@/lib/listFilters';
import { place } from '@/lib/local';

/**
 * The one table (component-standards §5).
 * columns: [{ key, label, render?, align?: 'right', className?, sortable?: 'sort-key' }]
 * rows: array of records; rowHref(row) makes the whole row a link (UI-13).
 * pagination: Laravel paginator object (data/links/from/to/total) — pass the
 *   paginator itself as `rows.data` + `pagination`.
 * sorting: { filters, onFilter } from useListFilter — renders clickable headers
 *   for columns carrying `sortable` (the server's sort-key whitelist).
 * A long table with neither is here as a whole: it gets its own search box.
 */
export default function DataTable({
    columns,
    rows,
    rowHref,
    rowClassName,
    pagination,
    sorting,
    emptyTitle = 'Nothing here yet',
    emptyMessage,
    emptyAction,
    emptyIcon,
}) {
    if (!rows || rows.length === 0) {
        return (
            <div className="bg-white rounded-xl shadow-sm border border-slate-200">
                <EmptyState title={emptyTitle} message={emptyMessage} action={emptyAction} icon={emptyIcon} />
            </div>
        );
    }

    const Find = pagination || sorting ? Fragment : FindRows;

    return (
        <div className="bg-white rounded-xl shadow-sm border border-slate-200 overflow-x-auto">
            <Find><table className="w-full text-sm">
                <thead>
                    <tr className="text-left">
                        {columns.map((col) => (
                            <th
                                key={col.key}
                                className={`whitespace-nowrap px-4 py-3 first:pl-6 last:pr-6 ${col.align === 'right' ? 'text-right' : ''} ${col.className ?? ''}`}
                            >
                                {col.sortable && sorting ? (
                                    <button
                                        type="button"
                                        onClick={() => sorting.onFilter(nextSort(sorting.filters, col.sortable))}
                                        className={`inline-flex items-center gap-1 uppercase tracking-wider hover:text-orange-700 ${
                                            sorting.filters.sort === col.sortable ? 'text-orange-600' : ''
                                        }`}
                                    >
                                        {col.label}
                                        {sorting.filters.sort === col.sortable
                                            ? (sorting.filters.dir === 'asc' ? <ArrowUp className="w-3.5 h-3.5" /> : <ArrowDown className="w-3.5 h-3.5" />)
                                            : <ArrowUpDown className="w-3.5 h-3.5 text-slate-500" />}
                                    </button>
                                ) : col.label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                    {rows.map((row, i) => {
                        const href = rowHref?.(row);
                        return (
                            <tr
                                key={row.id ?? i}
                                onClick={href ? () => router.visit(href) : undefined}
                                className={`${href ? 'cursor-pointer' : ''} ${rowClassName?.(row) ?? ''}`}
                            >
                                {columns.map((col) => (
                                    <td
                                        key={col.key}
                                        className={`px-4 py-2.5 first:pl-6 last:pr-6 ${
                                            col.align === 'right' ? 'text-right tabular-nums' : ''
                                        } ${col.className ?? ''}`}
                                    >
                                        {col.render ? col.render(row) : row[col.key]}
                                    </td>
                                ))}
                            </tr>
                        );
                    })}
                </tbody>
            </table></Find>

            {pagination && pagination.last_page > 1 && (
                <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-6 py-3 text-sm text-slate-700">
                    <span className="tabular-nums">
                        Showing {pagination.from}–{pagination.to} of {pagination.more ? `more than ${pagination.total.toLocaleString(place())}. Search, or choose dates, to see older ones` : pagination.total}
                    </span>
                    <div className="flex gap-1">
                        {pagination.links?.map((link, i) =>
                            link.url ? (
                                <Link
                                    key={i}
                                    href={link.url}
                                    preserveState
                                    preserveScroll
                                    className={`inline-flex min-h-10 min-w-10 items-center justify-center rounded-lg border px-3 ${
                                        link.active
                                            ? 'border-orange-700 bg-orange-700 text-white font-medium'
                                            : 'border-slate-300 bg-white text-slate-800 hover:bg-slate-100'
                                    }`}
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            ) : (
                                <span
                                    key={i}
                                    className="inline-flex min-h-10 min-w-10 items-center justify-center px-3 text-slate-500"
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            )
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
