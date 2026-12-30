// Many people at work at once in the very big shop of load:fill (docs/operations/speed-and-size.md).
//
//   node scripts/load-users.mjs --servers http://localhost:8031,http://localhost:8032 --users 200 --seconds 60 --login admin --password …
//
// Every user searches parts, opens lists and sells, with a few seconds of thinking between two clicks, as people do.
// It saves sales: use it only with a database whose name ends in "_load".
const arg = (name, or) => { const i = process.argv.indexOf(`--${name}`); return i < 0 ? or : process.argv[i + 1]; };
const servers = arg('servers', 'http://localhost:8031').split(',');
const users = Number(arg('users', 200)), seconds = Number(arg('seconds', 60)), think = Number(arg('think', 5));
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
const any = (list) => list[Math.floor(Math.random() * list.length)];

class Browser {
    constructor(base) { this.base = base; this.jar = new Map(); }
    keep(res) { for (const c of res.headers.getSetCookie()) { const [pair] = c.split(';'); const at = pair.indexOf('='); this.jar.set(pair.slice(0, at), pair.slice(at + 1)); } }
    async go(path, body = null, json = false) {
        const headers = { cookie: [...this.jar].map(([k, v]) => `${k}=${v}`).join('; '), accept: json ? 'application/json' : 'text/html' };
        if (body) Object.assign(headers, { 'content-type': 'application/json', 'x-xsrf-token': decodeURIComponent(this.jar.get('XSRF-TOKEN') ?? '') });
        const res = await fetch(this.base + path, { method: body ? 'POST' : 'GET', headers, body: body && JSON.stringify(body), redirect: 'manual' });
        this.keep(res);
        return { status: res.status, to: res.headers.get('location'), text: await res.text() };
    }
    async login(login, password) {
        await this.go('/login');
        const r = await this.go('/login', { login, username: login, email: login, password });
        if (r.status !== 302 || /\/login$/.test(r.to ?? '')) throw new Error(`no login at ${this.base}: ${r.status} ${r.to} ${r.text.slice(0, 200)}`);
    }
}

const times = {}, wrong = {};
async function timed(name, ok, run) {
    const from = performance.now();
    try { const r = await run(); if (!ok(r)) wrong[`${name}: ${r.status} ${r.to ?? ''}`] = (wrong[`${name}: ${r.status} ${r.to ?? ''}`] ?? 0) + 1; (times[name] ??= []).push(performance.now() - from); return r; } catch (e) { wrong[`${name}: ${e.message}`] = (wrong[`${name}: ${e.message}`] ?? 0) + 1; return null; }
}

const words = ['brake pads hilux', 'oil filter', 'clutch kit polo', 'shock absorber corolla', 'radiator', 'spark plug bmw', 'wheel bearing ranger', '-250417', 'ball joint 2005', 'water pump'];
const pages = ['/sales/invoices', '/inventory/parts', '/customers', '/sales/quotes', '/inventory/stock', '/finance/receipts'];
const until = Date.now() + seconds * 1000;

async function person(b, cash) {
    await wait(Math.random() * think * 1000);
    while (Date.now() < until) {
        const found = await timed('search', (r) => r.status === 200, () => b.go(`/sales/pos/part-lookup?q=${encodeURIComponent(any(words))}`, null, true));
        await wait(think * (500 + Math.random() * 1000));
        if (Math.random() < 0.3 && found?.status === 200) {
            const part = (JSON.parse(found.text).parts ?? []).find((p) => p.available > 3 && p.price > 0);
            if (part) {
                const amount = Math.round(part.price * 115) / 100;
                await timed('sale', (r) => r.status === 302 && !/sale=|error/.test(r.to), () => b.go('/sales/pos', { customer_id: cash, lines: [{ part_id: part.id, qty: 1 }], payments: [{ method: 'cash', amount }] }));
            }
        } else if (Math.random() < 0.6) await timed('page', (r) => r.status === 200, () => b.go(any(pages)));
        await wait(think * (500 + Math.random() * 1000));
    }
}

const browsers = await Promise.all(servers.map(async (s) => { const b = new Browser(s); await b.login(arg('login', 'admin'), arg('password', '')); return b; }));
const before = await browsers[0].go('/sales/pos/customer-lookup?q=cash', null, true);
const cash = JSON.parse(before.text).customers?.find((c) => c.is_walk_in)?.id ?? 1;
await Promise.all(Array.from({ length: users }, (_, i) => person(browsers[i % browsers.length], cash)));

const at = (list, p) => Math.round(list[Math.min(list.length - 1, Math.floor(list.length * p))]);
for (const [name, list] of Object.entries(times)) { list.sort((a, b) => a - b); console.log(name.padEnd(8), `${list.length} times`, `middle ${at(list, 0.5)} ms`, `19 of 20 within ${at(list, 0.95)} ms`, `longest ${at(list, 1)} ms`); }
console.log('wrong answers:', Object.keys(wrong).length ? wrong : 'none');
