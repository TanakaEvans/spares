import { place } from '@/lib/local';
const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
const n = (v) => Number(v).toFixed(2);
const row = (a, b, cls = '') => `<tr class="${cls}"><td>${esc(a)}</td><td class="r">${esc(b)}</td></tr>`;

/** The same slip as print/receipt-80mm, made on this PC. */
export function slipHtml(sale, shop) {
    const s = shop.slip;
    const at = new Date(sale.at);
    const excl = sale.lines.reduce((t, l) => t + l.excl, 0);
    const vat = sale.lines.reduce((t, l) => t + l.vat, 0);
    const pay = sale.payments[0];
    return `<!DOCTYPE html><html><head><meta charset="utf-8"><title>${esc(sale.number)}</title><style>
@page{size:80mm auto;margin:0}*{margin:0;padding:0;box-sizing:border-box}body{width:80mm;padding:3mm 5mm;overflow-wrap:anywhere;font:12px/1.35 ui-monospace,Consolas,monospace;color:#000}
table{width:100%;border-collapse:collapse}td{vertical-align:top}.r{text-align:right;white-space:nowrap}.c{text-align:center}.l{border-top:1px dashed #000;margin:6px 0}.b td{font-weight:700;font-size:14px}h1{font-size:15px}</style></head><body>
<div class="c"><h1>${esc(s.name)}</h1>${esc(s.address)}<br>${s.phone ? `Tel ${esc(s.phone)}<br>` : ''}${s.vat_number ? `VAT No: ${esc(s.vat_number)}<br>` : ''}<strong>${sale.vat_rate > 0 ? 'TAX INVOICE' : 'INVOICE'}</strong></div><div class="l"></div>
<table>${row(sale.number, `${at.toLocaleDateString(place())} ${at.toLocaleTimeString(place(), { hour: '2-digit', minute: '2-digit' })}`)}</table>Cashier: ${esc(sale.seller)}<div class="l"></div>
<table>${sale.lines.map((l) => `<tr><td colspan="2">${esc(l.part_number)} ${esc(l.description).slice(0, 60)}</td></tr>${row(`${n(l.qty)} x ${n(l.unit_price)}${l.discount_pct ? ` (-${l.discount_pct}%)` : ''}`, n(l.excl + l.vat))}`).join('')}</table><div class="l"></div>
<table>${row('Subtotal', n(excl))}${sale.vat_rate > 0 ? row(`VAT ${sale.vat_rate}%`, n(vat)) : ''}${row('TOTAL', `${shop.currency}${n(sale.total)}`, 'b')}</table><div class="l"></div>
<table>${row(pay.method === 'cash' ? 'Cash' : 'Card', n(pay.tendered ?? pay.amount))}${pay.tendered > pay.amount ? row('CHANGE', n(pay.tendered - pay.amount), 'b') : ''}</table><div class="l"></div>
<div class="c">${esc(s.footer)}<br>Thank you!</div></body></html>`;
}

export function printSlip(sale, shop) {
    const frame = document.createElement('iframe');
    frame.style.cssText = 'position:fixed;width:0;height:0;border:0;left:-9999px';
    frame.srcdoc = slipHtml(sale, shop);
    frame.onload = () => { frame.contentWindow.focus(); frame.contentWindow.print(); setTimeout(() => frame.remove(), 60000); };
    document.body.append(frame);
}
