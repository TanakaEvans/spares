// THE single status → colour map (component-standards.md §1, §7).
// Add new statuses HERE, never inline on a screen.
const STATUS_STYLES = {
    // Positive
    active: 'bg-green-100 text-green-800',
    complete: 'bg-green-100 text-green-800',
    completed: 'bg-green-100 text-green-800',
    posted: 'bg-green-100 text-green-800',
    paid: 'bg-green-100 text-green-800',
    settled: 'bg-green-100 text-green-800',
    unpaid: 'bg-yellow-100 text-yellow-800',
    approved: 'bg-green-100 text-green-800',
    received: 'bg-green-100 text-green-800',
    open: 'bg-green-100 text-green-800',
    // Neutral / draft
    draft: 'bg-slate-100 text-slate-600',
    waiting_approval: 'bg-yellow-100 text-yellow-800',
    not_approved: 'bg-red-100 text-red-800',
    part_ordered: 'bg-blue-100 text-blue-800',
    ordered: 'bg-blue-100 text-blue-800',
    done: 'bg-green-100 text-green-800',
    inactive: 'bg-slate-100 text-slate-500',
    pending: 'bg-slate-100 text-slate-600',
    never: 'bg-slate-100 text-slate-500',
    // In progress
    in_progress: 'bg-blue-100 text-blue-800',
    booked: 'bg-blue-100 text-blue-800',
    no_show: 'bg-red-100 text-red-800',
    allocated: 'bg-blue-100 text-blue-800',
    estimate_sent: 'bg-yellow-100 text-yellow-800',
    picking: 'bg-blue-100 text-blue-800',
    submitted: 'bg-blue-100 text-blue-800',
    confirmed: 'bg-blue-100 text-blue-800',
    dispatched: 'bg-blue-100 text-blue-800',
    to_pick: 'bg-amber-100 text-amber-900',
    in_transit: 'bg-blue-100 text-blue-800',
    partial: 'bg-blue-100 text-blue-800',
    counting: 'bg-blue-100 text-blue-800',
    review: 'bg-yellow-100 text-yellow-800',
    converted: 'bg-indigo-100 text-indigo-800',
    // Warning / attention
    awaiting_parts: 'bg-yellow-100 text-yellow-800',
    to_confirm: 'bg-yellow-100 text-yellow-800',
    requested: 'bg-yellow-100 text-yellow-800',
    wanted: 'bg-yellow-100 text-yellow-800',
    arrived: 'bg-green-100 text-green-800',
    issued: 'bg-green-100 text-green-800',
    awaiting_customer: 'bg-yellow-100 text-yellow-800',
    on_hold: 'bg-yellow-100 text-yellow-800',
    variance_review: 'bg-yellow-100 text-yellow-800',
    quality_check: 'bg-yellow-100 text-yellow-800',
    sent: 'bg-yellow-100 text-yellow-800',
    part_approved: 'bg-green-100 text-green-800',
    disputed: 'bg-yellow-100 text-yellow-800',
    expired: 'bg-yellow-100 text-yellow-800',
    closed: 'bg-slate-100 text-slate-600',
    locked: 'bg-slate-200 text-slate-700',
    // Danger
    overdue: 'bg-red-100 text-red-800',
    declined: 'bg-red-100 text-red-800',
    rejected: 'bg-red-100 text-red-800',
    defaulted: 'bg-red-100 text-red-800',
    blacklisted: 'bg-red-100 text-red-800',
    voided: 'bg-red-100 text-red-800',
    failed: 'bg-red-100 text-red-800',
    cancelled: 'bg-red-50 text-red-500 line-through',
    // Special
    special_order: 'bg-purple-100 text-purple-800',
    warranty: 'bg-purple-100 text-purple-800',
    invoiced: 'bg-indigo-100 text-indigo-800',
};

// Plain words for the stored status. A status that means something else on one
// kind of document passes its own `label`.
export const STATUS_WORDS = {
    draft: 'saved for later',
    waiting_approval: 'waiting for approval',
    part_ordered: 'partly ordered',
    submitted: 'ordered',
    confirmed: 'ordered',
    to_confirm: 'waiting for your answer',
    partial: 'part received',
    posted: 'done',
    matched: 'checked',
    disputed: 'does not match',
    converted: 'became an order',
    voided: 'cancelled',
    booked: 'booked',
    no_show: 'did not come',
    allocated: 'ready to start',
    estimate_sent: 'waiting for a yes',
    sent: 'waiting for a yes',
    part_approved: 'yes to a part of it',
    declined: 'customer said no',
    in_progress: 'being worked on',
    awaiting_parts: 'waiting for parts',
    awaiting_customer: 'waiting for the customer',
    quality_check: 'being checked',
    completed: 'finished',
    dispatched: 'on the way',
    to_pick: 'to pick',
    in_transit: 'on the way',
    variance_review: 'check the differences',
    review: 'check the differences',
    requested: 'not taken yet',
    wanted: 'waiting for the supplier',
    arrived: 'here, kept aside',
    not_needed: 'not needed',
    brought: 'brought by the customer',
    returned: 'put back',
    issued: 'taken from stock',
    inactive: 'not in use',
    active: 'in use',
};

export const statusWord = (status) => STATUS_WORDS[String(status ?? '').toLowerCase().replace(/[\s-]+/g, '_')] ?? String(status ?? '').replace(/_/g, ' ');

export default function StatusBadge({ status, label, className = '' }) {
    const key = String(status ?? '').toLowerCase().replace(/[\s-]+/g, '_');
    const style = STATUS_STYLES[key] ?? 'bg-slate-100 text-slate-600';
    const text = label ?? statusWord(status);

    return (
        <span className={`inline-block whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium first-letter:uppercase ${style} ${className}`}>
            {text}
        </span>
    );
}
