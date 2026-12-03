import http from '@/api/http';

export interface GeneralSettings {
    'app:name': string;
    'app:locale': string;
    'pterodactyl:auth:2fa_required': number;
}

export interface AdvancedSettings {
    'pterodactyl:guzzle:timeout': number;
    'pterodactyl:guzzle:connect_timeout': number;
    'pterodactyl:client_features:allocations:enabled': boolean;
    'pterodactyl:client_features:allocations:range_start': number | null;
    'pterodactyl:client_features:allocations:range_end': number | null;
    'pterodactyl:client_features:groups:enabled': boolean;
    'pterodactyl:client_features:schedules:per_schedule_task_limit': number;
    'pterodactyl:client_features:schedules:stuck_timeout': number;
    'pterodactyl:client_features:resource_history:enabled': boolean;
    'pterodactyl:client_features:resource_history:samples': number;
}

export interface MailSettings {
    enabled: boolean;
    'mail:mailers:smtp:host': string;
    'mail:mailers:smtp:port': number;
    'mail:mailers:smtp:encryption': string | null;
    'mail:mailers:smtp:username': string | null;
    'mail:from:address': string;
    'mail:from:name': string | null;
}

export interface CaptchaSettings {
    providers: Record<string, string>;
    'pterodactyl:captcha:provider': string;
    'pterodactyl:captcha:turnstile:site_key': string;
    'pterodactyl:captcha:turnstile:secret_key': string;
    'pterodactyl:captcha:hcaptcha:site_key': string;
    'pterodactyl:captcha:hcaptcha:secret_key': string;
    'pterodactyl:captcha:recaptcha:site_key': string;
    'pterodactyl:captcha:recaptcha:secret_key': string;
    'pterodactyl:captcha:cap:site_key': string;
    'pterodactyl:captcha:cap:secret_key': string;
    'pterodactyl:captcha:cap:server_url': string;
}

export interface CustomNavigationSettings {
    items: { label: string; url: string; icon: string }[];
}

export interface PasskeySettings {
    'passkeys:enabled': boolean;
    'passkeys:max_per_user': number;
    'passkeys:relying_party_id': string;
    'passkeys:allowed_origins': string;
}

export type TranslationField = 'api_url' | 'project_id' | 'cdn_url' | 'timeout';

export interface TranslationFieldValue {
    /** Saved in the panel; empty when not set. */
    value: string;
    /** Set in .env, which takes priority; null when not set. */
    env: string | null;
    default: string;
}

export interface TranslationSettings {
    api_key_from_env: boolean;
    api_key_saved: boolean;
    fields: Record<TranslationField, TranslationFieldValue>;
}

export interface SettingsResponse {
    general: GeneralSettings;
    advanced: AdvancedSettings;
    mail: MailSettings;
    captcha: CaptchaSettings;
    custom_navigation: CustomNavigationSettings;
    passkeys: PasskeySettings;
    translations: TranslationSettings;
    languages: Record<string, string>;
}

export const getSettings = (): Promise<SettingsResponse> => http.get('/admin/api/settings').then(({ data }) => data);

export const updateSettings = (group: string, values: Record<string, unknown>): Promise<void> =>
    http.patch(`/admin/api/settings/${group}`, values).then(() => undefined);

export interface TranslationPullResult {
    locale: string;
    status: 'updated' | 'unchanged' | 'not_published' | 'failed';
    keys?: number;
    error?: string;
}

export interface TranslationPullResponse {
    results: TranslationPullResult[];
    languages: Record<string, string>;
}

export const pullTranslations = (): Promise<TranslationPullResponse> =>
    http.post('/admin/api/settings/translations/pull').then(({ data }) => data);

/**
 * Check a Tolgee API key without saving: the given key, or else the key in use,
 * with any unsaved URL, project ID and timeout. Rejects with the reason on failure.
 */
export const testTranslationsKey = (
    values: { api_key?: string } & Partial<Record<TranslationField, string>> = {},
): Promise<{ languages: string[] }> =>
    http.post('/admin/api/settings/translations/test', values).then(({ data }) => data);
