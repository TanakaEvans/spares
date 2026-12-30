// Why a quantity is corrected: the same words on the form, the list and the page.
export const STOCK_REASONS = {
    opening: 'opening stock',
    correction: 'correction',
    damage: 'damage',
    write_off: 'write off',
    found: 'found',
    theft: 'theft',
    expiry: 'expiry',
};

export const stockReason = (code) => STOCK_REASONS[code] ?? String(code ?? '').replace('_', ' ');
