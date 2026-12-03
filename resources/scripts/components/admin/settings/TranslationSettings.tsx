import { useState } from 'react';
import { toast } from 'sonner';
import { errorToMessage, parseValidationErrors } from '@/api/admin/errors';
import {
    pullTranslations,
    type TranslationField,
    type TranslationPullResult,
    type TranslationSettings as TranslationValues,
    testTranslationsKey,
    updateSettings,
} from '@/api/admin/settings';
import { useSettings } from '@/api/admin/useSettings';
import { Field } from '@/components/admin/Field';
import { Input } from '@/components/elements/inputs';
import Spinner from '@/components/elements/Spinner';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/i18n/I18nProvider';

const setting = (field: TranslationField | 'api_key') => `hydrodactyl:translations:stored_${field}`;

/** The .env variable that overrides each panel setting. */
const ENV_NAMES: Record<TranslationField, string> = {
    api_url: 'TOLGEE_API_URL',
    project_id: 'TOLGEE_PROJECT_ID',
    cdn_url: 'TRANSLATIONS_CDN_URL',
    timeout: 'TRANSLATIONS_CDN_TIMEOUT',
};

const statusClass: Record<TranslationPullResult['status'], string> = {
    updated: 'text-green-400',
    unchanged: 'text-zinc-400',
    not_published: 'text-zinc-500',
    failed: 'text-red-400',
};

const PullCard = ({ languages, onPulled }: { languages: Record<string, string>; onPulled: () => void }) => {
    const { t } = useTranslation();
    const [pulling, setPulling] = useState(false);
    const [results, setResults] = useState<TranslationPullResult[] | null>(null);

    const pull = async () => {
        setPulling(true);

        try {
            const { results } = await pullTranslations();
            setResults(results);
            await onPulled();

            const count = (status: TranslationPullResult['status']) =>
                results.filter((result) => result.status === status).length;

            if (count('failed') > 0) {
                toast.error(t('ui.admin.settings.translations_pull_partial', { failed: count('failed') }));
            } else {
                toast.success(
                    t('ui.admin.settings.translations_pulled', {
                        updated: count('updated'),
                        unchanged: count('unchanged'),
                    }),
                );
            }
        } catch (error) {
            toast.error(errorToMessage(error, t('ui.admin.settings.translations_pull_failed')));
        } finally {
            setPulling(false);
        }
    };

    return (
        <div className='space-y-4 rounded-xl border border-mocha-400 bg-mocha-500 p-4 mb-4'>
            <div className='flex flex-col gap-3 md:flex-row md:items-center md:justify-between'>
                <div>
                    <h3 className='text-sm font-semibold text-zinc-100'>{t('ui.admin.settings.translations_title')}</h3>
                    <p className='text-sm text-zinc-400'>{t('ui.admin.settings.translations_description')}</p>
                </div>
                <Button type='button' onClick={() => void pull()} disabled={pulling} className='shrink-0'>
                    {pulling ? t('ui.admin.settings.translations_pulling') : t('ui.admin.settings.translations_pull')}
                </Button>
            </div>

            {results && (
                <ul className='grid grid-cols-1 gap-x-6 gap-y-1 text-sm sm:grid-cols-2'>
                    {results.map((result) => (
                        <li key={result.locale} className='flex justify-between gap-4' title={result.error}>
                            <span className='text-zinc-300'>{languages[result.locale] ?? result.locale}</span>
                            <span className={statusClass[result.status]}>
                                {t(`ui.admin.settings.translations_status_${result.status}`, {
                                    keys: result.keys ?? 0,
                                })}
                            </span>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
};

const ConnectionForm = ({ settings, onSaved }: { settings: TranslationValues; onSaved: () => void }) => {
    const { t } = useTranslation();
    const saved = (field: TranslationField) => settings.fields[field].value;
    const [values, setValues] = useState<Record<TranslationField, string>>({
        api_url: saved('api_url'),
        project_id: saved('project_id'),
        cdn_url: saved('cdn_url'),
        timeout: saved('timeout'),
    });
    const [apiKey, setApiKey] = useState('');
    const [submitting, setSubmitting] = useState(false);
    const [testing, setTesting] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const editable = (Object.keys(values) as TranslationField[]).filter((field) => settings.fields[field].env === null);
    const changed = editable.filter((field) => values[field].trim() !== saved(field));
    const keyEditable = !settings.api_key_from_env;

    // Tests the typed key (or the key in use) with the URL, project ID and timeout as typed.
    const test = async () => {
        setTesting(true);

        try {
            const { languages } = await testTranslationsKey({
                api_key: apiKey.trim() || undefined,
                ...Object.fromEntries(editable.map((field) => [field, values[field].trim()])),
            });
            toast.success(t('ui.admin.settings.translations_api_key_works', { count: languages.length }));
        } catch (error) {
            toast.error(errorToMessage(error, t('ui.admin.settings.translations_api_key_test_failed')));
        } finally {
            setTesting(false);
        }
    };

    // Only changed fields are sent. The saved key is never sent back, so an empty
    // key field keeps it; removing it is a separate, explicit action.
    const save = async (payload: Record<string, string>, successMessage: string) => {
        setSubmitting(true);
        setErrors({});

        try {
            await updateSettings('translations', payload);
            setApiKey('');
            await onSaved();
            toast.success(successMessage);
        } catch (error) {
            setErrors(parseValidationErrors(error));
            toast.error(errorToMessage(error, t('ui.admin.settings.save_failed')));
        } finally {
            setSubmitting(false);
        }
    };

    const submit = () => {
        const payload: Record<string, string> = Object.fromEntries(
            changed.map((field) => [setting(field), values[field].trim()]),
        );

        if (keyEditable && apiKey.trim() !== '') {
            payload[setting('api_key')] = apiKey.trim();
        }

        void save(payload, t('ui.admin.settings.saved'));
    };

    const textField = (field: TranslationField, label: string, hint: string, type = 'text') => {
        const { env, default: fallback } = settings.fields[field];

        return (
            <Field
                label={label}
                error={errors[setting(field)]}
            >
                <Input.Text
                    type={type}
                    autoComplete='off'
                    disabled={env !== null}
                    value={env ?? values[field]}
                    placeholder={fallback}
                    onChange={(event) => setValues({ ...values, [field]: event.target.value })}
                />
            </Field>
        );
    };

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                submit();
            }}
            className='space-y-4 rounded-xl border border-mocha-400 bg-mocha-500 p-4'
        >
            <div>
                <h3 className='text-sm font-semibold text-zinc-100'>
                    {t('ui.admin.settings.translations_connection_title')}
                </h3>
                <p className='text-sm text-zinc-400'>{t('ui.admin.settings.translations_connection_description')}</p>
            </div>

            {textField(
                'api_url',
                t('ui.admin.settings.translations_site_url'),
                'url',
            )}

            <Field
                label={t('ui.admin.settings.translations_api_key')}
                error={errors[setting('api_key')]}
                hint={
                    keyEditable
                        ? ''
                        : t('ui.admin.settings.translations_api_key_env')
                }
            >
                <Input.Text
                    type='password'
                    autoComplete='off'
                    disabled={!keyEditable}
                    value={apiKey}
                    placeholder={
                        settings.api_key_from_env || settings.api_key_saved
                            ? '••••••••'
                            : t('ui.admin.settings.translations_api_key_placeholder')
                    }
                    onChange={(event) => setApiKey(event.target.value)}
                />
            </Field>

            <div className='grid grid-cols-1 gap-4 md:grid-cols-2'>
                {textField(
                    'project_id',
                    t('ui.admin.settings.translations_project_id'),
                )}
                {textField(
                    'timeout',
                    t('ui.admin.settings.translations_timeout'),
                    'number',
                )}
            </div>

            {textField(
                'cdn_url',
                t('ui.admin.settings.translations_cdn_url'),
                'url',
            )}

            <div className='flex justify-end gap-2'>
                {(apiKey.trim() !== '' || settings.api_key_saved || settings.api_key_from_env) && (
                    <Button
                        type='button'
                        variant='secondary'
                        disabled={testing || submitting}
                        onClick={() => void test()}
                    >
                        {testing
                            ? t('ui.admin.settings.translations_api_key_testing')
                            : t('ui.admin.settings.translations_api_key_test')}
                    </Button>
                )}
                {keyEditable && settings.api_key_saved && (
                    <Button
                        type='button'
                        variant='secondary'
                        disabled={submitting}
                        onClick={() =>
                            void save({ [setting('api_key')]: '' }, t('ui.admin.settings.translations_api_key_removed'))
                        }
                    >
                        {t('ui.admin.settings.translations_api_key_remove')}
                    </Button>
                )}
                <Button
                    type='submit'
                    disabled={submitting || (changed.length === 0 && (!keyEditable || apiKey.trim() === ''))}
                >
                    {t('ui.common.save')}
                </Button>
            </div>
        </form>
    );
};

const TranslationSettings = () => {
    const { data, mutate } = useSettings();

    if (!data) {
        return (
            <div className='flex items-center justify-center py-16'>
                <Spinner centered size={Spinner.Size.LARGE} />
            </div>
        );
    }

    return (
        <div className='space-y-6'>
            <PullCard languages={data.languages} onPulled={mutate} />
            <ConnectionForm settings={data.translations} onSaved={mutate} />
        </div>
    );
};

export default TranslationSettings;
