import { useEffect, useRef } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { BookOpen, Home, LifeBuoy, LogOut, UserRound, Menu, Search } from 'lucide-react';
import BranchSwitcher from '@/Components/BranchSwitcher';
import NotificationBell from '@/Components/NotificationBell';
import { openCommandPalette } from '@/Components/CommandPalette';
import { useCan } from '@/lib/can';
import { homeRoute, visibleNavs } from '@/nav';

const CAME_FROM = 'nav.module';

/** The module the user is working in; decides which menu a shared screen shows. */
export function cameFrom() {
    try { return sessionStorage.getItem(CAME_FROM); } catch { return null; }
}
export function rememberModule(key) {
    try { sessionStorage.setItem(CAME_FROM, key); } catch { /* storage blocked: the page's own menu is used */ }
}

/** The one place a module has a colour: its icon tile on the bar. */
const ICON_COLOUR = {
    home: 'text-orange-700',
    sales: 'text-emerald-700',
    purchasing: 'text-blue-700',
    inventory: 'text-amber-700',
    workshop: 'text-violet-700',
    finance: 'text-green-800',
    reports: 'text-sky-700',
    'system-admin': 'text-rose-700',
};

/** A wider break on the bar: Home, daily work, money and figures, the business itself. */
const GROUPS = [['home'], ['sales', 'purchasing', 'inventory', 'workshop'], ['finance', 'reports'], ['system-admin']];
const groupOf = (key) => GROUPS.findIndex((g) => g.includes(key));

/** One module: icon tile and name. The open one is a folder tab that joins the dark menu below it. */
function Tab({ href, onClick, label, icon: Icon, colour, active, newGroup = false, current = 'true' }) {
    return (
        <>
            {label !== 'Home' && <span aria-hidden="true" className={`my-3 shrink-0 self-stretch rounded-full ${newGroup ? 'mx-1.5 w-1 bg-orange-950/40' : 'w-px bg-white/40'}`} />}
            <Link
                href={href}
                onClick={onClick}
                aria-current={active ? current : undefined}
                className={`group mt-1 flex h-[3.25rem] shrink-0 flex-col items-center justify-center gap-0.5 rounded-t-xl px-2.5 text-xs font-semibold text-white outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-white min-[1360px]:flex-row min-[1360px]:gap-2 min-[1360px]:text-base ${
                    active ? 'bg-slate-900 shadow-[inset_0_3px_0_#fb923c]' : 'hover:bg-orange-800'}`}
            >
                <span className={`flex h-6 w-6 items-center justify-center rounded-md bg-white shadow-sm transition-transform group-hover:-translate-y-0.5 motion-reduce:transform-none min-[1360px]:h-8 min-[1360px]:w-8 min-[1360px]:rounded-lg ${colour}`}>
                    <Icon className="h-4 w-4 min-[1360px]:h-5 min-[1360px]:w-5" />
                </span>
                <span className="whitespace-nowrap leading-none">{label}</span>
            </Link>
        </>
    );
}

/** The bar across the top of every screen: Home and the modules this user works in, one click each. */
export default function ModuleBar({ activeKey = null, onOpenMenu }) {
    const { auth } = usePage().props;
    const { can } = useCan();
    const tabsRef = useRef(null);
    const navs = visibleNavs(can);
    const tool = 'flex h-11 items-center gap-2 rounded-lg px-2.5 text-white hover:bg-orange-800 outline-none focus-visible:ring-2 focus-visible:ring-white';

    // On a phone the bar scrolls sideways: keep the current module in view.
    useEffect(() => {
        const centre = () => {
            const bar = tabsRef.current;
            const el = bar?.querySelector('[aria-current]');
            if (el) bar.scrollLeft = el.offsetLeft - (bar.clientWidth - el.offsetWidth) / 2;
        };
        centre();
        document.fonts?.ready.then(centre); // the names get wider when the font arrives
    }, [activeKey]);

    return (
        <header className="fixed inset-x-0 top-0 z-30 flex h-14 items-center bg-orange-700 shadow-md">
            {onOpenMenu && (
                <button type="button" onClick={onOpenMenu} aria-label="Open menu" className={`${tool} ml-1 shrink-0 lg:hidden`}>
                    <Menu className="h-6 w-6" />
                </button>
            )}
            <nav ref={tabsRef} aria-label="Modules" className="relative flex min-w-0 flex-1 overflow-x-auto pl-1.5 [scrollbar-width:none]">
                <Tab href={route('dashboard')} label="Home" icon={Home} colour={ICON_COLOUR.home} active={activeKey === 'home'} current="page" />
                {navs.map((nav, i) => (
                    <Tab
                        key={nav.moduleKey}
                        href={route(homeRoute(nav, can))}
                        onClick={() => rememberModule(nav.moduleKey)}
                        label={nav.moduleLabel}
                        icon={nav.moduleIcon}
                        colour={ICON_COLOUR[nav.moduleKey]}
                        active={activeKey === nav.moduleKey}
                        newGroup={groupOf(nav.moduleKey) !== groupOf(navs[i - 1]?.moduleKey ?? 'home')}
                    />
                ))}
            </nav>
            <div className="flex h-full shrink-0 items-center gap-0.5 border-l border-orange-950/30 bg-orange-800/60 px-1.5">
                <BranchSwitcher className={tool} />
                <button type="button" onClick={openCommandPalette} title="Search parts, customers and documents (Ctrl+K)" className={tool}>
                    <Search className="h-5 w-5" /><span className="hidden xl:inline">Search</span>
                </button>
                <Link href={route('guide.index')} title="How to use the system" aria-label="User guide" className={`${tool} hidden sm:flex`}><BookOpen className="h-5 w-5" /></Link>
                {can('help.ask') && <Link href={route('help.ask', { from: route().current() })} title="Ask SparesPro for help" aria-label="Ask SparesPro for help" className={tool}><LifeBuoy className="h-5 w-5" /></Link>}
                <NotificationBell dark />
                <Link href={route('password.two-step')} title="My sign-in" aria-label="My sign-in" className={tool}><UserRound className="h-5 w-5" /><span className="hidden max-w-40 truncate 2xl:inline">{auth?.user?.name}</span></Link>
                <button type="button" onClick={() => router.post(route('logout'))} title="Log out" className={tool}>
                    <LogOut className="h-5 w-5" /><span className="hidden lg:inline">Log out</span>
                </button>
            </div>
        </header>
    );
}
