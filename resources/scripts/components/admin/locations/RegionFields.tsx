import { useMemo } from 'react';
import { Field } from '@/components/admin/Field';
import Dropdown from '@/components/elements/Dropdown';
import { Input } from '@/components/elements/inputs';
import { useTranslation } from '@/i18n/I18nProvider';
import { COUNTRY_CODES, countryName, flagEmoji } from '@/lib/regions';

interface Props {
    flag: string;
    name: string;
    onFlagChange: (value: string) => void;
    onNameChange: (value: string) => void;
    errors: Record<string, string>;
}

/**
 * Flag and name inputs for a location's region. Every node assigned to the
 * location inherits the region set here.
 */
const RegionFields = ({ flag, name, onFlagChange, onNameChange, errors }: Props) => {
    const { t, locale } = useTranslation();

    const options = useMemo(
        () => [
            { value: '', label: t('ui.admin.locations.region_no_flag') },
            ...COUNTRY_CODES.map((code) => ({ value: code, label: countryName(code, locale), code }))
                .sort((a, b) => a.label.localeCompare(b.label, locale))
                .map(({ code, label }) => ({ value: code, label: `${flagEmoji(code)} ${label}` })),
        ],
        [t, locale],
    );

    return (
        <div className='grid grid-cols-1 gap-4 sm:grid-cols-2'>
            <Field
                label={t('ui.admin.locations.region_flag')}
                error={errors.region_flag}
                hint={t('ui.admin.locations.region_flag_hint')}
                optional
            >
                <Dropdown
                    value={flag}
                    onChange={onFlagChange}
                    options={options}
                    placeholder={t('ui.admin.locations.region_no_flag')}
                    searchable
                />
            </Field>
            <Field
                label={t('ui.admin.locations.region_name')}
                error={errors.region_name}
                hint={t('ui.admin.locations.region_name_hint')}
                optional
            >
                <Input.Text value={name} onChange={(event) => onNameChange(event.target.value)} />
            </Field>
        </div>
    );
};

export default RegionFields;
