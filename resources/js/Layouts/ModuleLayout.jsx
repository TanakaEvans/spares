import { Head, Link, router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { ChevronDown, ChevronsLeft, ChevronsRight, Plus, X } from 'lucide-react';
import FlashToasts from '@/Components/FlashToasts';
import { PageGuidePanel, PageGuideTrigger, usePageGuide } from '@/Components/PageGuide';
import OfflineBand from '@/Components/OfflineBand';
import CommandPalette from '@/Components/CommandPalette';
import PlatformNotes from '@/Components/PlatformNotes';
import ModuleBar, { cameFrom, rememberModule } from '@/Components/ModuleBar';
import { useCan } from '@/lib/can';
import { activeItem, homeRoute, navForRoute, opens, visibleNavs } from '@/nav';

/**
 * The ONE module shell (component-standards §1a). Modules run across the top;
 * the sidebar holds only the current module's items, each with its icon, in sections that can be
 * folded: daily work first, set-up last. Nav configs
 * (resources/js/nav/*.js) are CONTENT ONLY:
 *
 * navConfig = {
 *   moduleKey, moduleLabel, moduleIcon,
 *   action?,   // { label, route }, or a list of them (the first this person may use): the most common task, the button at the top
 *   home?,     // the screen the module opens on (default: the first item)
 *   sections: [{ title, setup?, items: [{ label, route, icon, hint, match?, bare? }] }],
 * }
 *
 * setup: the section starts folded.
 * match: route-name prefix that makes the item active (default: route minus ".index").
 * hint:  the plain sentence shown under the page title. bare: the screen draws its own header.
 */
function useStored(key, initial) {
    const [value, setValue] = useState(() => {
        try {
            const raw = localStorage.getItem(key);
            return raw === null ? initial : JSON.parse(raw);
        } catch {
            return initial;
        }
    });
    const set = useCallback((next) => {
        setValue(next);
        try { localStorage.setItem(key, JSON.stringify(next)); } catch { /* storage full or blocked: state still works */ }
    }, [key]);
    return [value, set];
}

function NavItem({ item, active, rail, count = 0 }) {
    const Icon = item.icon;
    return (
        <Link
            href={route(item.route)}
            prefetch="hover"
            cacheFor={30000}
            title={rail ? item.label : undefined}
            aria-label={rail ? (count > 0 ? `${item.label}, ${count} waiting` : item.label) : undefined}
            aria-current={active ? 'page' : undefined}
            className={`mx-2 flex min-h-10 items-center gap-3 rounded-lg py-1.5 text-base outline-none focus-visible:ring-2 focus-visible:ring-orange-400 ${rail ? 'justify-center' : 'px-3'} ${
                active ? 'bg-white font-semibold text-slate-900' : 'text-slate-200 hover:bg-slate-800 hover:text-white'
            }`}
        >
            <Icon className={`h-5 w-5 shrink-0 ${active ? 'text-orange-700' : ''}`} />
            {!rail && <span className="flex-1 leading-tight">{item.label}</span>}
            {/* How many wait for a person (shared navCounts; only queue screens carry one). */}
            {!rail && count > 0 && (
                <span aria-label={`${count} waiting`} className="shrink-0 rounded-full bg-orange-600 px-1.5 py-0.5 text-xs font-semibold tabular-nums leading-none text-white">
                    {count > 99 ? '99+' : count}
                </span>
            )}
        </Link>
    );
}

function Sidebar({ nav, current, rail = false, onToggleRail }) {
    const { can } = useCan();
    const { navCounts } = usePage().props;
    const active = activeItem(nav, current);
    const sections = nav.sections.map((x) => ({ ...x, items: x.items.filter((i) => opens(i, can)) })).filter((x) => x.items.length > 0);
    const action = [nav.action ?? []].flat().find((a) => can(a.route));
    const [folds, setFolds] = useStored(`nav.sections.${nav.moduleKey}`, {});

    // Keep the sidebar where the user left it: Inertia remounts the layout per page.
    const navRef = useRef(null);
    const scrollKey = `nav.scroll.${nav.moduleKey}`;
    useLayoutEffect(() => {
        const el = navRef.current;
        if (!el) return;
        try { el.scrollTop = Number(sessionStorage.getItem(scrollKey) ?? 0); } catch { /* start at the top */ }
        el.querySelector('[aria-current="page"]')?.scrollIntoView({ block: 'nearest' });
    }, [scrollKey, current]);

    return (
        <div className="flex h-full flex-col bg-slate-900">
            <nav
                ref={navRef}
                onScroll={(e) => { try { sessionStorage.setItem(scrollKey, String(e.currentTarget.scrollTop)); } catch { /* not remembered */ } }}
                className="flex-1 space-y-0.5 overflow-y-auto py-3 [scrollbar-color:var(--color-slate-600)_transparent] [scrollbar-width:thin]"
                aria-label={`${nav.moduleLabel} menu`}
            >
                {action && (
                    <Link
                        href={route(action.route)}
                        title={rail ? action.label : undefined}
                        aria-label={action.label}
                        className="mx-2 mb-2 flex min-h-11 items-center justify-center gap-2 rounded-lg bg-orange-700 px-2 text-base font-bold text-white outline-none hover:bg-orange-800 focus-visible:ring-2 focus-visible:ring-white"
                    >
                        <Plus className="h-5 w-5 shrink-0" />{!rail && action.label}
                    </Link>
                )}
                {sections.map((section, n) => {
                    const here = section.items.includes(active);
                    const open = here || (folds[section.title] ?? !section.setup);
                    const items = open && section.items.map((item) => <NavItem key={item.route} item={item} active={item === active} rail={rail} count={navCounts?.[item.route]} />);
                    // One short list needs no heading; in the narrow menu a line is enough.
                    if (sections.length === 1) return <div key={section.title}>{items}</div>;
                    return (
                        <div key={section.title} role="group" aria-label={section.title} className={n > 0 ? 'mt-2 border-t border-slate-800 pt-2' : ''}>
                            <button
                                type="button"
                                onClick={() => setFolds({ ...folds, [section.title]: !open })}
                                disabled={here}
                                aria-expanded={open}
                                title={rail ? section.title : undefined}
                                aria-label={rail ? section.title : undefined}
                                className={`mx-2 flex min-h-9 w-[calc(100%-1rem)] items-center gap-2 rounded-lg text-left text-sm font-semibold text-slate-300 outline-none enabled:hover:bg-slate-800 focus-visible:ring-2 focus-visible:ring-orange-400 ${rail ? 'justify-center' : 'px-3'}`}
                            >
                                {!rail && <span className="flex-1 leading-tight">{section.title}</span>}
                                <ChevronDown className={`h-4 w-4 shrink-0 ${open ? '' : '-rotate-90'} ${here ? 'opacity-40' : ''}`} />
                            </button>
                            {items}
                        </div>
                    );
                })}
            </nav>
            {onToggleRail && (
                <button
                    type="button"
                    onClick={onToggleRail}
                    title={rail ? 'Show the menu names' : 'Make the menu smaller'}
                    className={`flex min-h-11 items-center gap-3 border-t border-slate-800 text-sm text-slate-300 hover:bg-slate-800 ${rail ? 'justify-center' : 'px-5'}`}
                >
                    {rail ? <ChevronsRight className="h-5 w-5" /> : <><ChevronsLeft className="h-5 w-5" /> Make menu smaller</>}
                </button>
            )}
        </div>
    );
}

/**
 * Pages describe their own trail; the first two steps are renamed to match the
 * menu so the words on the page and in the sidebar are always the same.
 */
function trailFor(breadcrumbs, nav, item, current, can) {
    const crumbs = breadcrumbs.map((c) => ({ ...c }));
    const home = homeRoute(nav, can);
    if (crumbs[0]?.href?.includes('/modules/') && nav.moduleKey === 'home') crumbs[0] = { label: nav.moduleLabel, href: route('dashboard') };
    else if (crumbs[0]?.href?.includes('/modules/')) crumbs[0] = { label: nav.moduleLabel, href: home ? route(home) : undefined };
    if (item && crumbs[1] && (crumbs[1].href === route(item.route) || (crumbs.length === 2 && current === item.route))) crumbs[1].label = item.label;
    return crumbs;
}

export default function ModuleLayout({ navConfig, title, breadcrumbs = [], actions = null, heading = false, children }) {
    const { can } = useCan();
    const { features } = usePage().props; // also: re-render on every visit so the current route below is fresh
    const current = route().current() ?? '';
    const nav = useMemo(() => navForRoute(current, visibleNavs(can), cameFrom(), navConfig), [current, can, navConfig]);
    const item = activeItem(nav, current);
    const onItemPage = item !== null && current === item.route;
    const [mobileOpen, setMobileOpen] = useState(false);
    const [rail, setRail] = useStored('nav.rail', false);
    const guide = usePageGuide();
    const crumbs = trailFor(breadcrumbs, nav, item, current, can);

    useEffect(() => rememberModule(nav.moduleKey), [nav]);
    useEffect(() => router.on('navigate', () => setMobileOpen(false)), []);

    return (
        <>
            <FlashToasts />
            <CommandPalette />
            <OfflineBand />
            <div className="min-h-screen bg-slate-100 pt-14">
                <ModuleBar activeKey={nav.moduleKey} onOpenMenu={() => setMobileOpen(true)} />

                <aside className={`fixed bottom-0 left-0 top-14 z-20 hidden lg:block ${rail ? 'w-16' : 'w-64'}`}>
                    <Sidebar nav={nav} current={current} rail={rail} onToggleRail={() => setRail(!rail)} />
                </aside>

                {mobileOpen && (
                    <div className="fixed inset-0 z-40 lg:hidden">
                        <div className="absolute inset-0 bg-slate-900/50" onClick={() => setMobileOpen(false)} />
                        <aside className="absolute inset-y-0 left-0 w-72"><Sidebar nav={nav} current={current} /></aside>
                        <button type="button" onClick={() => setMobileOpen(false)} aria-label="Close menu" className="absolute left-[18.5rem] top-3 rounded-lg bg-white p-2.5 shadow">
                            <X className="h-5 w-5" />
                        </button>
                    </div>
                )}

                <div className={rail ? 'lg:pl-16' : 'lg:pl-64'}>
                    <div className="flex min-h-12 items-center gap-4 border-b border-slate-200 bg-white px-4 py-1.5 lg:px-6">
                        <nav className="flex min-w-0 flex-1 items-center gap-1.5 text-sm" aria-label="Where you are">
                            {crumbs.map((crumb, i) => (
                                <span key={i} className="flex min-w-0 items-center gap-1.5">
                                    {i > 0 && <span className="text-slate-400">›</span>}
                                    {crumb.href && i < crumbs.length - 1
                                        ? <Link href={crumb.href} className="truncate text-slate-600 hover:text-orange-700">{crumb.label}</Link>
                                        : <span className="truncate font-semibold text-slate-800">{crumb.label}</span>}
                                </span>
                            ))}
                        </nav>
                        <PageGuideTrigger open={guide.open} onToggle={guide.toggle} />
                    </div>

                    <main className="p-4 lg:p-6">
                        <PageGuidePanel open={guide.open} onClose={guide.close} />
                        <PlatformNotes />
                        {features?.read_only && (
                            <p className="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-base text-amber-900">This part of SparesPro is switched off. You can read and print this, but not change it.</p>
                        )}
                        {/* `heading`: a page below a menu screen that lets the layout write its title too. */}
                        {((onItemPage && !item.bare) || heading) && (
                            <div className="mb-5 flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h1 className="text-2xl font-semibold text-slate-900">{onItemPage ? item.label : title}</h1>
                                    {onItemPage && item.hint && <p className="mt-1 text-base text-slate-600">{item.hint}</p>}
                                </div>
                                {actions}
                            </div>
                        )}
                        {children}
                    </main>
                </div>
            </div>
            {/* After the page's own <Head>, so the browser tab uses the menu's name too. */}
            <Head title={onItemPage ? item.label : title} />
        </>
    );
}
