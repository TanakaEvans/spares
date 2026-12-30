import StatusBadge from '@/Components/StatusBadge';

const STATE = { active: ['in_progress', 'Paying off'], completed: ['completed', 'Collected'], cancelled: ['cancelled', 'Cancelled'] };

/** Where a lay-by stands, in the words of the shop. */
export default function LaybyStatus({ layby }) {
    const [status, label] = layby.ready ? ['completed', 'Ready to collect'] : STATE[layby.status] ?? [layby.status];
    return <StatusBadge status={status} label={label} />;
}
