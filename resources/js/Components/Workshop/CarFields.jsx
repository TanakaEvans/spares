import { useEffect, useState } from 'react';
import { input, Field } from '@/Components/Workshop/kit';
import Select from '@/Components/Select';

/** Make and model of a car: the models follow the make. `set(key, value)` changes one field. */
export default function CarFields({ data, set, errors = {}, makes }) {
    const [models, setModels] = useState([]);
    useEffect(() => {
        if (!data.make_id) { setModels([]); return undefined; }
        let on = true;
        window.axios.get(route('workshop.vehicles.models', { make_id: data.make_id })).then((r) => { if (on) setModels(r.data.models); }).catch(() => {});
        return () => { on = false; };
    }, [data.make_id]);

    return (
        <>
            <Field label="Make" error={errors.make_id}>
                <Select value={data.make_id ?? ''} onChange={(e) => { set('make_id', e.target.value); set('model_id', ''); }} className={input}>
                    <option value="">Not sure</option>{makes.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
                </Select>
            </Field>
            <Field label="Model" error={errors.model_id}>
                <Select value={data.model_id ?? ''} disabled={!data.make_id} onChange={(e) => set('model_id', e.target.value)} className={`${input} disabled:bg-slate-100`}>
                    <option value="">{data.make_id ? 'Not sure' : 'Choose the make first'}</option>{models.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
                </Select>
            </Field>
        </>
    );
}
