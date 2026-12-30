import { getMeta, setMeta } from './store';

// Four digits keep a passer-by out; they do not protect secrets, so the PC keeps none.
const hex = (buf) => [...new Uint8Array(buf)].map((x) => x.toString(16).padStart(2, '0')).join('');

async function hash(pin, salt) {
    const key = await crypto.subtle.importKey('raw', new TextEncoder().encode(pin), 'PBKDF2', false, ['deriveBits']);
    return hex(await crypto.subtle.deriveBits({ name: 'PBKDF2', hash: 'SHA-256', salt: new TextEncoder().encode(salt), iterations: 300000 }, key, 256));
}

export const people = async () => (await getMeta('people')) ?? [];

export async function setPin(user, pin) {
    const salt = hex(crypto.getRandomValues(new Uint8Array(16)));
    const list = (await people()).filter((p) => p.id !== user.id);
    await setMeta('people', [...list, { id: user.id, name: user.name, salt, hash: await hash(pin, salt), tries: 0 }]);
}

/** @returns {Promise<'ok'|'wrong'|'locked'>} */
export async function checkPin(id, pin) {
    const list = await people();
    const person = list.find((p) => p.id === id);
    if (!person || person.tries >= 5) return 'locked';
    const ok = (await hash(pin, person.salt)) === person.hash;
    await setMeta('people', list.map((p) => (p.id === id ? { ...p, tries: ok ? 0 : p.tries + 1 } : p)));
    return ok ? 'ok' : person.tries + 1 >= 5 ? 'locked' : 'wrong';
}

/** Signed in with internet: a locked PIN works again. */
export async function unlock(id) {
    const list = await people();
    if (list.some((p) => p.id === id && p.tries > 0)) await setMeta('people', list.map((p) => (p.id === id ? { ...p, tries: 0 } : p)));
}
