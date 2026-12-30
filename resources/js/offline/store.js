// What this PC keeps for selling without internet. Plain IndexedDB: it survives a restart.
const DB = 'sparespro-till';
let opening = null;

function open() {
    opening ??= new Promise((resolve, reject) => {
        const req = indexedDB.open(DB, 1);
        req.onupgradeneeded = () => {
            const db = req.result;
            db.createObjectStore('meta');
            db.createObjectStore('parts', { keyPath: 'id' });
            db.createObjectStore('sales', { keyPath: 'key' });
        };
        req.onsuccess = () => { req.result.onversionchange = () => { req.result.close(); opening = null; }; resolve(req.result); };
        req.onerror = () => { opening = null; reject(req.error); };
    });
    return opening;
}

/** Runs `work(store…)` and resolves only when the PC has really written it. */
async function tx(names, mode, work) {
    const db = await open();
    return new Promise((resolve, reject) => {
        const t = db.transaction(names, mode, mode === 'readwrite' ? { durability: 'strict' } : undefined);
        let answer;
        t.oncomplete = () => resolve(answer?.result);
        t.onerror = () => reject(t.error);
        t.onabort = () => reject(t.error ?? new Error('Not saved'));
        answer = work(...names.map((n) => t.objectStore(n)));
    });
}

export const usable = typeof indexedDB !== 'undefined' && 'serviceWorker' in navigator && window.isSecureContext;

export const getMeta = (key) => tx(['meta'], 'readonly', (m) => m.get(key));
export const setMeta = (key, value) => tx(['meta'], 'readwrite', (m) => { m.put(value, key); });
export const allParts = () => tx(['parts'], 'readonly', (p) => p.getAll());
export const allSales = () => tx(['sales'], 'readonly', (s) => s.getAll());
export const dropSales = (keys) => tx(['sales'], 'readwrite', (s) => { keys.forEach((k) => s.delete(k)); });

/** The new copy replaces the old one in one go, so a broken download never leaves half a price list. */
export const replaceParts = (parts, shop) => tx(['parts', 'meta'], 'readwrite', (p, m) => {
    p.clear();
    parts.forEach((x) => p.put(x));
    m.put({ ...shop, at: Date.now() }, 'shop');
});

/** Gives the slip its number and keeps the sale in the same step: never a number without its sale, never one number twice. */
export function keepSale(sale) {
    return tx(['sales', 'meta'], 'readwrite', (s, m) => {
        const out = {};
        const ask = m.get('number');
        ask.onsuccess = () => {
            const shopAsk = m.get('shop');
            shopAsk.onsuccess = () => {
                const shop = shopAsk.result;
                const next = Math.max(ask.result ?? 0, shop.last_number ?? 0) + 1;
                out.result = { ...sale, number: shop.prefix + String(next).padStart(6, '0') };
                m.put(next, 'number');
                s.add(out.result);
            };
        };
        return out;
    });
}

export const forgetTill = () => tx(['meta', 'parts'], 'readwrite', (m, p) => { m.clear(); p.clear(); });

export function newKey() {
    if (crypto.randomUUID) return crypto.randomUUID();
    const b = crypto.getRandomValues(new Uint8Array(16));
    return [...b].map((x) => x.toString(16).padStart(2, '0')).join('');
}
