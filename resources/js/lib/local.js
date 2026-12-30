// What the country of the shop decides on the screen: how numbers and dates are
// written, which day it is, the name of the tax office. The server writes it on
// the <html> tag (views/partials/place.blade.php), so it also works offline.
const tag = () => (typeof document === 'undefined' ? {} : document.documentElement);

/** For toLocaleString() and toLocaleDateString(). */
export const place = () => (tag().lang?.includes('-') ? tag().lang : 'en-ZA');
export const country = () => tag().dataset?.country ?? '';
export const taxOffice = () => tag().dataset?.taxOffice || 'the tax office';

/** The shop's day as 2026-12-22, also just after midnight. `add`: that many days later. */
export const today = (add = 0) => new Date(Date.now() + add * 86400000).toLocaleDateString('en-CA', { timeZone: tag().dataset?.zone || undefined });
/** A day as people here write it: 23 Dec 2026. */
export const day = (date) => (date ? new Date(String(date).length === 10 ? `${date}T00:00:00` : date).toLocaleDateString(place(), { day: 'numeric', month: 'short', year: 'numeric' }) : '');
/** Any date a number of days later, counted without a clock so no day is lost. */
export const daysAfter = (date, add) => new Date(Date.parse(`${String(date).slice(0, 10)}T00:00:00Z`) + add * 86400000).toISOString().slice(0, 10);
