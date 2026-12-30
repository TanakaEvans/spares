import { Link } from '@inertiajs/react';
import { Badge, Card, Layout, Table } from './kit';

export default function Health({ businesses, updates, release, failed_jobs, waiting_jobs }) {
    return (
        <Layout title="Health"><div className="space-y-4">
            <Card><p>Version now: <strong>{release}</strong> · background jobs waiting: <strong>{waiting_jobs}</strong> · failed: <strong className={failed_jobs ? 'text-red-700' : ''}>{failed_jobs}</strong></p></Card>
            <Card title="Every shop, worst first"><Table head={['Business', 'Last backup', 'System check', 'Version']} rows={businesses.map((b) => [<Link href={route('businesses.show', b.id)} className="text-orange-800 underline">{b.name}</Link>, <span className={b.backup_late ? 'font-medium text-red-700' : ''}>{b.backup ?? 'Never'}</span>, <Badge status={b.health} />, b.release === release ? b.release : <strong className="text-amber-800">{b.release}</strong>])} /></Card>
            <Card title="Last updates"><Table head={['When', 'Business', 'Version', 'Result', 'Message']} rows={updates.map((u) => [u.created_at.slice(0, 16).replace('T', ' '), u.business_id, u.version, u.result, u.message])} /></Card>
        </div></Layout>
    );
}
