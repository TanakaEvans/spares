import { Link } from '@inertiajs/react';
import DataTable from '@/Components/DataTable';
import { Buttons, ListErrors, Tile, columnsFor } from '@/Components/ListCells';
import { useCan } from '@/lib/can';
import ModuleLayout from '@/Layouts/ModuleLayout';
import { NAVS, activeItem } from '@/nav';

/** A module in one view: figures that open the list behind them, and the first lines of the most important lists. */
export default function Overview({ menu, tiles = [], lists = [], buttons = [] }) {
    const { can } = useCan();
    const nav = NAVS.find((n) => n.moduleKey === menu);
    const label = activeItem(nav, route().current() ?? '')?.label ?? nav.moduleLabel;
    return (
        <ModuleLayout navConfig={nav} title={label} breadcrumbs={[{ label: nav.moduleLabel, href: route('modules.show', menu) }, { label }]} actions={<Buttons items={buttons} />}>
            <div className="space-y-6">
                <ListErrors />
                {tiles.length > 0 && <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">{tiles.map((t) => <Tile key={t.label} tile={can(t.route) ? t : { ...t, route: null }} />)}</div>}
                {lists.map((l) => (
                    <section key={l.title}>
                        <div className="mb-2 flex flex-wrap items-baseline justify-between gap-3">
                            <h2 className="text-lg font-semibold text-slate-900">{l.title}</h2>
                            {l.more && can(l.more.route) && <Link href={route(l.more.route)} className="inline-flex min-h-10 items-center text-base font-medium text-orange-800 underline underline-offset-2">{l.more.label}</Link>}
                        </div>
                        <DataTable columns={columnsFor(l.columns, l.rows)} rows={l.rows} emptyTitle={l.empty} />
                    </section>
                ))}
            </div>
        </ModuleLayout>
    );
}
