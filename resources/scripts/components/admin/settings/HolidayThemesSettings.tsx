import { useState } from 'react';
import { toast } from 'sonner';
import { errorToMessage, parseValidationErrors } from '@/api/admin/errors';
import { type HolidayThemesSettings as HolidayValues, updateSettings } from '@/api/admin/settings';
import { useSettings } from '@/api/admin/useSettings';
import { Field } from '@/components/admin/Field';
import Dropdown from '@/components/elements/Dropdown';
import Spinner from '@/components/elements/Spinner';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/i18n/I18nProvider';
import type { TranslationKey } from '@/i18n/types';

const THEMES = ['halloween', 'christmas', 'easter'] as const;

const Toggle = ({ value, onChange }: { value: boolean; onChange: (value: boolean) => void }) => {
    const { t } = useTranslation();

    return (
        <Dropdown
            value={value ? 'true' : 'false'}
            onChange={(next) => onChange(next === 'true')}
            options={[
                { value: 'false', label: t('common.disabled') },
                { value: 'true', label: t('common.enabled') },
            ]}
        />
    );
};

const HolidayThemesForm = ({ settings, onSaved }: { settings: HolidayValues; onSaved: () => void }) => {
    const { t } = useTranslation();
    const [values, setValues] = useState<HolidayValues>(settings);
    const [submitting, setSubmitting] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const save = async () => {
        setSubmitting(true);
        setErrors({});

        try {
            await updateSettings('holiday-themes', { 'app:holiday_themes': values });
            await onSaved();
            toast.success(t('admin.settings.saved'));
        } catch (error) {
            setErrors(parseValidationErrors(error));
            toast.error(errorToMessage(error, t('admin.settings.save_failed')));
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                void save();
            }}
            className='space-y-4 rounded-xl border border-mocha-400 bg-mocha-500 p-4'
        >
            <div>
                <h2 className='text-sm font-semibold text-cream-50'>{t('admin.settings.holiday_title')}</h2>
                <p className='mt-1 text-xs text-cream-400/50'>{t('admin.settings.holiday_description')}</p>
            </div>

            <div className='grid grid-cols-1 md:grid-cols-3 gap-4'>
                {THEMES.map((theme) => (
                    <Field
                        key={theme}
                        label={t(`admin.settings.holiday_${theme}` as TranslationKey)}
                        error={errors[`app:holiday_themes.${theme}`]}
                        hint={t(`admin.settings.holiday_${theme}_hint` as TranslationKey)}
                    >
                        <Toggle value={values[theme]} onChange={(value) => setValues({ ...values, [theme]: value })} />
                    </Field>
                ))}
            </div>

            <Field
                label={t('admin.settings.holiday_always_on')}
                error={errors['app:holiday_themes.always_on']}
                hint={t('admin.settings.holiday_always_on_hint')}
            >
                <Toggle value={values.always_on} onChange={(value) => setValues({ ...values, always_on: value })} />
            </Field>

            <div className='flex justify-end'>
                <Button type='submit' disabled={submitting}>
                    {t('common.save')}
                </Button>
            </div>
        </form>
    );
};

const HolidayThemesSettings = () => {
    const { data, mutate } = useSettings();

    if (!data) {
        return (
            <div className='flex items-center justify-center py-16'>
                <Spinner centered size={Spinner.Size.LARGE} />
            </div>
        );
    }

    return <HolidayThemesForm settings={data.holiday_themes} onSaved={mutate} />;
};

export default HolidayThemesSettings;
