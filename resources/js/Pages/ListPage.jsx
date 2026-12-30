import DataTable from '@/Components/DataTable';
import ListToolbar from '@/Components/ListToolbar';
import Select from '@/Components/Select';
import { Buttons, ListErrors, Tile, columnsFor } from '@/Components/ListCells';
import { useCan } from '@/lib/can';
import { useListFilter } from '@/lib/listFilters';
import ModuleLayout from '@/Layouts/ModuleLayout';
import { NAVS, activeItem, home } from '@/nav';

/** Any list with nothing special about it; what is in it comes from App\Support\ListPage. */
export default function ListPage({ menu, columns, rows, pages = null, filters, search = null, dates = false, tiles = [], buttons = [], note = null, empty = 'Nothing here yet.', pick = null }) {
    useCan();
    const current = route().current() ?? '';
    const nav = [home, ...NAVS].find((n) => n.moduleKey === menu);
    const label = activeItem(nav, current)?.label ?? nav.moduleLabel;
    const filter = useListFilter(current, filters);
    const file = route(current, { ...Object.fromEntries(Object.entries(filters).filter(([, v]) => v)), format: 'csv' });
    const tools = (
        <>
            {pick && (
                <Select value={filters[pick.key] ?? ''} onChange={(e) => filter({ [pick.key]: e.target.value })} aria-label={pick.label} className="min-h-[2.625rem] rounded-lg border border-slate-300 bg-white px-3 text-sm">
                    <option value="">{pick.label}</option>
                    {Object.entries(pick.options).map(([value, text]) => <option key={value} value={value}>{text}</option>)}
                </Select>
            )}
            <a href={file} className="inline-flex min-h-[2.625rem] items-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-medium text-slate-800 hover:bg-slate-50">Excel (CSV)</a>
        </>
    );
    return (
        <ModuleLayout navConfig={nav} title={label} breadcrumbs={[{ label: nav.moduleLabel, href: menu === 'home' ? route('dashboard') : route('modules.show', menu) }, { label }]} actions={<Buttons items={buttons} />}>
            <div className="space-y-4">
                <ListErrors />
                {search !== null || dates ? <Toolbar filters={filters} filter={filter} search={search} dates={dates}>{tools}</Toolbar> : <div className="flex flex-wrap gap-3">{tools}</div>}
                {tiles.length > 0 && <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">{tiles.map((t) => <Tile key={t.label} tile={t} />)}</div>}
                <DataTable columns={columnsFor(columns, rows)} rows={rows} pagination={pages ?? undefined} sorting={pages ? { filters, onFilter: filter } : undefined} emptyTitle="Nothing to show" emptyMessage={empty} />
                {note && <p className="text-base text-slate-700">{note}</p>}
            </div>
        </ModuleLayout>
    );
}

/** The usual toolbar; a report without a search has only its days. */
function Toolbar({ filters, filter, search, dates, children }) {
    if (search !== null) return <ListToolbar filters={filters} onFilter={filter} searchPlaceholder={search} dateRange={dates}>{children}</ListToolbar>;
    const box = (key, label) => <label className="flex items-center gap-2 text-sm text-slate-800">{label}<input type="date" value={filters[key] ?? ''} onChange={(e) => filter({ [key]: e.target.value })} className="min-h-[2.625rem] rounded-lg border border-slate-300 bg-white px-3 text-sm" /></label>;
    return <div className="flex flex-wrap items-center gap-3">{box('date_from', 'From')}{box('date_to', 'to')}{children}</div>;
}
