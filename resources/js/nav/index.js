// The seven menus, in the order they appear across the top, and the rules for
// choosing between them (docs/design/navigation-and-layout.md §2).
import finance from './finance';
import home from './home';
import inventory from './inventory';
import purchasing from './purchasing';
import reports from './reports';
import sales from './sales';
import systemAdmin from './system-admin';
import workshop from './workshop';

export const NAVS = [sales, purchasing, inventory, workshop, finance, reports, systemAdmin];

/** Home is on the bar for everybody, so it is not one of the seven; its menu is found like the others. */
export { home };

export const itemsOf = (nav) => nav.sections.flatMap((s) => s.items);
/** May this person open the item? Home's own screens are for everybody who can sign in. */
export const opens = (item, can) => item.everybody || can(item.route);
const matchOf = (item) => item.match ?? item.route.replace(/\.index$/, '');
const isUnder = (current, prefix) => current === prefix || current.startsWith(`${prefix}.`);

/** The menu item the current screen belongs to: the longest route-prefix match. */
export function activeItem(nav, current) {
    return itemsOf(nav)
        .filter((item) => isUnder(current, matchOf(item)))
        .sort((a, b) => matchOf(b).length - matchOf(a).length)[0] ?? null;
}

/**
 * Modules this user has work in. A few screens sit in two menus; a module whose
 * only permitted screens are already in another visible menu is left out, so a
 * cashier does not get "Money" just for taking account payments.
 */
export function visibleNavs(can) {
    const allowed = NAVS.map((nav) => ({ nav, routes: itemsOf(nav).map((i) => i.route).filter(can) }));
    const countIn = (r) => NAVS.filter((nav) => itemsOf(nav).some((i) => i.route === r)).length;
    const shown = allowed.filter(({ routes }) => routes.some((r) => countIn(r) === 1));
    for (const entry of allowed) {
        const covered = (r) => shown.some((s) => s.routes.includes(r));
        if (!shown.includes(entry) && entry.routes.some((r) => !covered(r))) shown.push(entry);
    }
    return allowed.filter((entry) => shown.includes(entry)).map(({ nav }) => nav);
}

/** Which menu to show: the one owning this screen; for a shared screen, the one the user came from. */
export function navForRoute(current, visible, cameFrom, fallback) {
    const hits = [home, ...visible]
        .map((nav) => ({ nav, length: matchOf(activeItem(nav, current) ?? { route: '' }).length }))
        .filter((h) => h.length > 0);
    const best = Math.max(0, ...hits.map((h) => h.length));
    const owners = hits.filter((h) => h.length === best).map((h) => h.nav);
    return owners.find((nav) => nav.moduleKey === cameFrom)
        ?? owners.find((nav) => nav.moduleKey === fallback?.moduleKey)
        ?? owners[0]
        ?? fallback;
}

/** The screen a module opens on for this user. */
export function homeRoute(nav, can) {
    return [nav.home, ...itemsOf(nav).map((i) => i.route)].find((r) => r && can(r)) ?? null;
}
