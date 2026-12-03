import type { Translate, TranslationKey } from '@/i18n/types';

const ERROR_KEYS: Record<string, TranslationKey> = {
    UserCancelledError: 'ui.passkeys.errors.cancelled',
    AbortError: 'ui.passkeys.errors.cancelled',
    NotAllowedError: 'ui.passkeys.errors.cancelled',
    NotSupportedError: 'ui.passkeys.errors.not_supported',
    PasskeyExistsError: 'ui.passkeys.errors.exists',
    InvalidStateError: 'ui.passkeys.errors.exists',
    InvalidDomainError: 'ui.passkeys.errors.invalid_domain',
    UnexpectedResponseError: 'ui.passkeys.errors.unexpected_response',
    SecurityError: 'ui.passkeys.errors.security',
    TimeoutError: 'ui.passkeys.errors.timeout',
    ConstraintError: 'ui.passkeys.errors.constraint',
    NotReadableError: 'ui.passkeys.errors.unavailable',
};

const AUTHENTICATOR_KEYS: Record<string, TranslationKey> = {
    'Google Password Manager': 'ui.passkeys.authenticators.google_password_manager',
    'Microsoft Password Manager': 'ui.passkeys.authenticators.microsoft_password_manager',
    'Chrome on Mac': 'ui.passkeys.authenticators.chrome_on_mac',
    'iCloud Keychain (Managed)': 'ui.passkeys.authenticators.icloud_keychain_managed',
    'Apple Passwords': 'ui.passkeys.authenticators.apple_passwords',
    'Windows Hello': 'ui.passkeys.authenticators.windows_hello',
};

const PASSWORD_MANAGER_SUFFIX = ' Password Manager';

const MESSAGE_KEYS: Record<string, TranslationKey> = {
    'The passkey operation was cancelled.': 'ui.passkeys.errors.cancelled',
    'Passkeys are not supported in this browser.': 'ui.passkeys.errors.not_supported',
    'This device is already registered as a passkey.': 'ui.passkeys.errors.exists',
    'An unknown error occurred.': 'ui.passkeys.errors.unknown',
    'Passkey not recognized. It may have been removed from your account.': 'ui.passkeys.errors.not_recognized',
    'Unable to verify passkey. Please try again.': 'ui.passkeys.errors.verify_failed',
    'Unable to register passkey. Please try again.': 'ui.passkeys.errors.register_failed',
    'Unable to register this passkey.': 'ui.passkeys.errors.register_failed',
    'Invalid credential format.': 'ui.passkeys.errors.invalid_credential',
    'Passkey verification session expired. Please try again.': 'ui.passkeys.errors.verification_expired',
    'Passkey registration session expired. Please try again.': 'ui.passkeys.errors.registration_expired',
    'Unable to sign in with this account.': 'ui.passkeys.errors.sign_in_failed',
};

export const passkeyAuthenticatorLabel = (label: string | null, t: Translate): string => {
    if (!label) {
        return t('ui.passkeys.authenticators.unknown');
    }

    const key = AUTHENTICATOR_KEYS[label];

    if (key) {
        return t(key);
    }

    if (label.endsWith(PASSWORD_MANAGER_SUFFIX)) {
        const brand = label.slice(0, -PASSWORD_MANAGER_SUFFIX.length).trim();

        if (brand) {
            return t('ui.passkeys.authenticators.password_manager', { brand });
        }
    }

    return label;
};

export const isPasswordConfirmationError = (error: unknown): boolean => {
    if (typeof error !== 'object' || error === null) {
        return false;
    }

    const status =
        (error as { status?: unknown }).status ?? (error as { response?: { status?: unknown } }).response?.status;

    return status === 423;
};

export const passkeyErrorMessage = (error: unknown, t: Translate): string => {
    if (!(error instanceof Error)) {
        return t('ui.passkeys.errors.unknown');
    }

    const key = ERROR_KEYS[error.name] ?? MESSAGE_KEYS[error.message];

    if (key) {
        return t(key);
    }

    return error.message || t('ui.passkeys.errors.unknown');
};
