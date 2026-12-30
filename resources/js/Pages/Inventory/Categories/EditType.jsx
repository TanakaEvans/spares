import { useForm } from '@inertiajs/react';
import FormField from '@/Components/FormField';
import RecordDialog from '@/Components/RecordDialog';
import TaxFields from '@/Components/TaxFields';

export default function EditType({ type, onClose }) {
    const { data, setData, patch, processing, errors, isDirty } = useForm({
        name: type.name, is_active: !!type.is_active, vat_type: type.vat_type ?? '', hs_code: type.hs_code ?? '',
    });

    return (
        <RecordDialog
            open onClose={onClose} title={`Change ${type.name}`} description="Every part of this type follows it, unless the part has its own."
            processing={processing} dirty={isDirty} submitDisabled={!data.name}
            onSubmit={() => patch(route('inventory.categories.update', type.id), { preserveScroll: true, onSuccess: onClose })}
        >
            <FormField label="Name" htmlFor="type-name" required error={errors.name}>
                <input id="type-name" value={data.name} onChange={(e) => setData('name', e.target.value)} />
            </FormField>
            <TaxFields data={data} setData={setData} errors={errors} above={type.parent_id ? 'the type above it' : 'other goods'} />
            <label className="flex items-center gap-2 text-base text-slate-800">
                <input type="checkbox" checked={data.is_active} onChange={(e) => setData('is_active', e.target.checked)} />
                We use this part type
            </label>
        </RecordDialog>
    );
}
