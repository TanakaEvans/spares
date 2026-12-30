import FormField from '@/Components/FormField';
import Select from '@/Components/Select';
import { useFeatures } from '@/lib/can';
import { taxOffice } from '@/lib/local';

/** VAT type and HS code. Empty means: as `above` says. Used on a part and on a part type. */
export default function TaxFields({ data, setData, errors, above }) {
    const { has } = useFeatures();
    if (!has('money.vat')) return null;

    return (
        <>
            <FormField label="VAT" htmlFor="tax-type" error={errors.vat_type} help={`Leave it as it is unless ${taxOffice()} says otherwise`}>
                <Select id="tax-type" value={data.vat_type ?? ''} onChange={(e) => setData('vat_type', e.target.value)}>
                    <option value="">Same as {above}</option>
                    <option value="standard">Normal VAT</option>
                    <option value="zero">Zero-rated (0%)</option>
                    <option value="exempt">Exempt from VAT</option>
                </Select>
            </FormField>
            <FormField label="HS code" htmlFor="tax-hs" error={errors.hs_code} help={`4 or 8 digits. Empty: same as ${above}`}>
                <input id="tax-hs" inputMode="numeric" maxLength={8} value={data.hs_code ?? ''} onChange={(e) => setData('hs_code', e.target.value.replace(/\D/g, ''))} />
            </FormField>
        </>
    );
}
