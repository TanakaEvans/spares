import { allSales, dropSales, getMeta, replaceParts, setMeta } from './store';

const HOUR = 3600e3;
const heads = (till) => ({ headers: { 'X-Till': till.id, 'X-Till-Secret': till.secret } });

/** One tab at a time, so two open tabs do not send the same thing side by side. */
const alone = (name, work) => (navigator.locks ? navigator.locks.request(`till-${name}`, { ifAvailable: true }, (lock) => (lock ? work() : null)) : work());

export const registerWorker = async () => {
    const reg = await navigator.serviceWorker.register('/sw.js');
    await navigator.serviceWorker.ready;
    return reg;
};

/** Renew the kept page, so it is always the program the shop runs now. */
export async function keepPage() {
    const reg = await navigator.serviceWorker.ready;
    return new Promise((resolve, reject) => {
        const ch = new MessageChannel();
        const late = setTimeout(() => reject(new Error('slow')), 60000);
        ch.port1.onmessage = (e) => { clearTimeout(late); e.data.ok ? resolve() : reject(new Error(e.data.error)); };
        reg.active.postMessage('keep', [ch.port2]);
    });
}

/** Fetch the price list again when it is older than an hour. */
export const refreshCopy = (force = false) => alone('copy', async () => {
    const till = await getMeta('till');
    const old = await getMeta('shop');
    if (!till || (!force && old && Date.now() - old.at < HOUR)) return;
    const parts = [];
    let shop = null;
    for (let after = 0; after !== null;) {
        const { data } = await window.axios.get(route('sales.pos.offline.data', { after }), heads(till));
        shop ??= data.shop;
        parts.push(...data.parts);
        after = data.next;
    }
    await replaceParts(parts, shop);
    await keepPage();
});

/** Send what is waiting. A sale leaves this PC only after the server said it has it. */
export const sendSales = () => alone('send', async () => {
    const till = await getMeta('till');
    if (!till) return null;
    let waiting = await allSales();
    let answer;
    do {
        const part = waiting.slice(0, 20);
        ({ data: answer } = await window.axios.post(route('sales.pos.offline.send'), { sales: part, waiting: waiting.length }, heads(till)));
        const taken = answer.results.filter((r) => r.status !== 'unreadable').map((r) => r.key);
        if (taken.length) await dropSales(taken);
        if (part.length && !taken.length) break;
        waiting = await allSales();
    } while (waiting.length);
    if (answer.active === false && !waiting.length) await setMeta('stopped', true);
    return { left: waiting.length, active: answer.active };
});
