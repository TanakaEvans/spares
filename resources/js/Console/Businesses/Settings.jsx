import { Card, Layout, Table } from '../kit';

const FROM = { branch: 'Branch', business: 'The shop chose it', platform: 'Set by us', limit: 'Held by our limit', country: 'Its country', default: 'Starting value' };

export default function Settings({ business, settings }) {
    const groups = [...new Set(settings.map((s) => s.group))];
    return (
        <Layout title={`Settings of ${business.name}`} back={{ href: route('businesses.show', business.id), label: business.name }}>
            <div className="space-y-4">
                {groups.map((g) => (
                    <Card key={g} title={g}>
                        <Table head={['Setting', 'Value', 'Where from', 'Branches with their own']} rows={settings.filter((s) => s.group === g).map((s) => [
                            s.label, s.value ?? 'Their own text', <>{FROM[s.source]}{s.limit && <span className="block text-sm text-slate-600">{s.limit}</span>}</>, s.branches || '',
                        ])} />
                    </Card>
                ))}
            </div>
        </Layout>
    );
}
