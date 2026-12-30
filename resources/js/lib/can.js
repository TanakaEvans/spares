import { useCallback } from 'react';
import { usePage } from '@inertiajs/react';

/**
 * Permission helpers for the UI. The server shares `auth.routes`: the route
 * names the user may open (`['*']` for Superuser), and `features`: what this
 * business uses. Screens hide what the user may not do and what is switched
 * off; the server still enforces both.
 */
export function canWith(routes, routeName) {
    if (!routeName) return true;
    if (!routes || routes.includes('*')) return true;
    return routes.includes(routeName);
}

export function useCan() {
    const { auth, hosted, features } = usePage().props;
    const routes = auth?.routes;
    const can = useCallback(
        (routeName) => !hosted?.hidden.includes(routeName) && !features?.hidden.includes(routeName) && canWith(routes, routeName),
        [routes, hosted, features],
    );
    return { can, routes: routes ?? ['*'] };
}

/** has('workshop'): does this business use it? (config/features.php) */
export function useFeatures() {
    const { features } = usePage().props;
    return { has: useCallback((key) => !features || features.on.includes(key), [features]) };
}

/** VAT lines: shown to a VAT-registered business, and on older documents that have VAT. */
export function VatOnly({ amount = 0, children }) {
    const { has } = useFeatures();
    return has('money.vat') || Number(amount) !== 0 ? children : null;
}
