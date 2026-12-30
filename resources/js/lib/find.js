const plain = (s) => String(s ?? '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
const tight = (s) => s.replace(/[^\p{L}\p{N}]/gu, '');

/** Does a text have every typed word, in any order? "bp 100" also finds BP-100. */
export function matcher(query) {
    const all = plain(query).trim();
    const words = all.split(/\s+/).filter(Boolean);
    const joined = tight(all);
    return (text) => {
        const t = plain(text);
        return words.every((w) => t.includes(w)) || (joined.length > 2 && tight(t).includes(joined));
    };
}
