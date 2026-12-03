import { useCallback, useEffect, useRef, useState } from 'react';

import { useTranslation } from '@/i18n/I18nProvider';
import CaptchaManager from '@/lib/captcha';

interface CaptchaProps {
    onSuccess?: (token: string) => void;
    onError?: (error: unknown) => void;
    onExpired?: () => void;
    className?: string;
    theme?: 'light' | 'dark' | 'auto';
    size?: 'normal' | 'compact' | 'invisible' | 'flexible';
}

export default function Captcha({
    onSuccess,
    onError,
    onExpired,
    className,
    theme = 'dark',
    size = 'flexible',
}: CaptchaProps) {
    const { t } = useTranslation();
    const containerRef = useRef<HTMLDivElement>(null);
    const widgetIdRef = useRef<string | null>(null);
    const [, setWidgetId] = useState<string | null>(null);
    const [isLoading, setIsLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);

    // Use refs to store the latest callback values to avoid recreating the effect
    const onSuccessRef = useRef(onSuccess);
    const onErrorRef = useRef(onError);
    const onExpiredRef = useRef(onExpired);

    // Update refs when callbacks change
    useEffect(() => {
        onSuccessRef.current = onSuccess;
        onErrorRef.current = onError;
        onExpiredRef.current = onExpired;
    });

    const handleSuccess = useCallback((token: string) => {
        onSuccessRef.current?.(token);
    }, []);

    const handleError = useCallback(
        (err: unknown) => {
            setError(t('ui.auth.captcha.verification_failed'));
            onErrorRef.current?.(err);
        },
        [t],
    );

    const handleExpired = useCallback(() => {
        setError(t('ui.auth.captcha.expired'));
        onExpiredRef.current?.();
    }, [t]);

    useEffect(() => {
        if (!CaptchaManager.isEnabled()) {
            return;
        }

        let mounted = true;

        const initializeCaptcha = async () => {
            if (!containerRef.current) return;

            setIsLoading(true);
            setError(null);

            try {
                await CaptchaManager.loadSdk();

                if (!mounted) return;

                const id = await CaptchaManager.renderWidget(containerRef.current, {
                    theme,
                    size,
                    onSuccess: handleSuccess,
                    onError: handleError,
                    onExpired: handleExpired,
                });

                if (mounted && id) {
                    widgetIdRef.current = id;
                    setWidgetId(id);
                }
            } catch (_err) {
                if (mounted) {
                    setError(t('ui.auth.captcha.load_failed'));
                }
            } finally {
                if (mounted) {
                    setIsLoading(false);
                }
            }
        };

        initializeCaptcha();

        return () => {
            mounted = false;
            if (widgetIdRef.current) {
                CaptchaManager.removeWidget();
                widgetIdRef.current = null;
            }
        };
    }, [theme, size, handleSuccess, handleExpired, handleError, t]);

    // Set up event listeners for captcha events
    useEffect(() => {
        const handleSuccess = (_event: CustomEvent) => {
            setError(null);
        };

        const handleError = (_event: CustomEvent) => {
            setError(t('ui.auth.captcha.verification_failed'));
        };

        const handleExpired = (_event: CustomEvent) => {
            setError(t('ui.auth.captcha.expired'));
        };

        window.addEventListener('captcha:success', handleSuccess as EventListener);
        window.addEventListener('captcha:error', handleError as EventListener);
        window.addEventListener('captcha:expired', handleExpired as EventListener);

        return () => {
            window.removeEventListener('captcha:success', handleSuccess as EventListener);
            window.removeEventListener('captcha:error', handleError as EventListener);
            window.removeEventListener('captcha:expired', handleExpired as EventListener);
        };
    }, [t]);

    // Don't render anything if captcha is disabled
    if (!CaptchaManager.isEnabled()) {
        return null;
    }

    return (
        <div className={className}>
            <div ref={containerRef} />
            {isLoading && <div className='text-sm text-gray-500 mt-2'>{t('ui.auth.captcha.loading')}</div>}
            {error && <div className='text-sm text-red-500 mt-2'>{error}</div>}
        </div>
    );
}

/**
 * Get the captcha response
 */
export function getCaptchaResponse(): string | null {
    if (!CaptchaManager.isEnabled()) {
        return null;
    }

    return CaptchaManager.getResponse();
}

/**
 * Reset the captcha widget
 */
export function resetCaptcha(): void {
    CaptchaManager.resetWidget();
}

/**
 * Remove the captcha widget
 */
export function removeCaptcha(): void {
    CaptchaManager.removeWidget();
}

/**
 * Create a hidden input field for form submission
 */
export function createCaptchaHiddenInput(formElement: HTMLFormElement): HTMLInputElement | null {
    return CaptchaManager.createHiddenInput(formElement);
}
