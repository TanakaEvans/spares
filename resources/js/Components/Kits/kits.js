import { round2 } from '@/Components/Pos/posMath';

/**
 * Kits on a sale, a quote or an order. They are kept beside the lines as
 * {ref, kit_id, level, qty, picks, old_unit_in, work}; `work` is the answer of
 * KitService, so the screen never works out a kit price itself.
 */
export async function workOut(kit, customerId, branchId) {
    const { data } = await window.axios.post(route('sales.kits.work-out', kit.kit_id), {
        level: kit.level ?? 'good', qty: Number(kit.qty) || 1, picks: kit.picks ?? {}, customer_id: customerId ?? null, branch_id: branchId ?? null,
    });
    return data;
}

export const newRef = () => Math.random().toString(36).slice(2, 10);

/** What the server needs to make the same lines again. */
export const kitPayload = (kits) => kits.map(({ kit_id, level, qty, picks, old_unit_in }) => ({ kit_id, level, qty, picks, old_unit_in: !!old_unit_in }));

export const kitTotal = (k) => round2(k.work.incl + (k.old_unit_in ? 0 : k.work.deposit));

/** Prices again for another customer; a kit that cannot be reached keeps what it had. */
export const refreshKits = (kits, customerId) => Promise.all(kits.map(async (k) => {
    try { return { ...k, work: (await workOut(k, customerId)).kit }; } catch { return k; }
}));

export const kitProblem = (kits) => {
    const bad = kits.find((k) => k.work.problem);
    return bad ? `${bad.work.name}: ${bad.work.problem}` : null;
};
