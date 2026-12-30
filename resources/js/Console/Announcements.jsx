import { router } from '@inertiajs/react';
import { Action, Card, Layout, Table } from './kit';

export default function Announcements({ announcements, plans }) {
    return (
        <Layout title="Announcements" actions={<Action primary label="New announcement" url={route('announcements.store')} reason={false} fields={[{ name: 'title', label: 'Title', required: true }, { name: 'body', label: 'Text', type: 'textarea', required: true }, { name: 'audience', label: 'Who sees it', type: 'select', options: [['all', 'All shops'], ['plan', 'One plan'], ['release', 'One version']], value: 'all', required: true }, { name: 'audience_value', label: `Plan (${Object.keys(plans).join(', ')}) or version` }, { name: 'starts_at', label: 'From', type: 'datetime-local', required: true }, { name: 'ends_at', label: 'Until', type: 'datetime-local', required: true }]} />}>
            <Card><Table head={['Title', 'Text', 'Who', 'From', 'Until', '']} rows={announcements.map((a) => [a.title, a.body, a.audience_value ?? 'All', a.starts_at.slice(0, 16).replace('T', ' '), a.ends_at.slice(0, 16).replace('T', ' '), new Date(a.ends_at) > new Date() && <button type="button" className="text-orange-800 underline" onClick={() => router.post(route('announcements.stop', a.id))}>Stop</button>])} /></Card>
        </Layout>
    );
}
