import { useStoreState } from 'easy-peasy';
import { Fragment } from 'react';

import Code from '@/components/elements/Code';
import { useTranslation } from '@/i18n/I18nProvider';

type Props = Readonly<{
    byKey?: string;
}>;

const FlashMessageRender = ({ byKey }: Props) => {
    const { t } = useTranslation();
    const items = useStoreState((state) => state.flashes.items);
    const flashes = byKey ? items.filter((flash) => flash.key === byKey) : items;

    const getFlashStyles = (type: string) => {
        switch (type) {
            case 'success':
                return {
                    container: 'border-brand-300/50 bg-brand-300/10',
                    title: 'text-brand-300',
                    icon: '✓',
                };
            case 'error':
                return {
                    container: 'border-brand-600/50 bg-brand-600/10',
                    title: 'text-brand-600',
                    icon: '✕',
                };
            case 'warning':
                return {
                    container: 'border-brand-500/50 bg-brand-500/10',
                    title: 'text-brand-500',
                    icon: '⚠',
                };
            default:
                return {
                    container: 'border-brand/50 bg-brand/10',
                    title: 'text-brand',
                    icon: 'ℹ',
                };
        }
    };

    return flashes.length ? (
        <div className='space-y-3'>
            {flashes.map((flash) => {
                const styles = getFlashStyles(flash.type);
                const flashTitle = flash.title ?? (flash.type === 'error' ? t('ui.common.error') : undefined);

                return (
                    <Fragment key={flash.id || flash.type + flash.message}>
                        <div
                            className={`
                                flex items-start gap-3 p-4 rounded-2xl border
                                bg-[var(--color-bg)] backdrop-blur-sm
                                ${styles.container}
                                transition-all duration-200 ease-in-out
                                hover:shadow-lg hover:scale-[1.02]
                            `}
                            role='alert'
                        >
                            <span
                                className={`
                                flex-shrink-0 w-6 h-6 rounded-full
                                flex items-center justify-center text-sm font-bold
                                ${styles.title}
                            `}
                            >
                                {styles.icon}
                            </span>

                            <div className='flex-1 min-w-0'>
                                {flashTitle && (
                                    <h3
                                        className={`
                                        font-bold text-base mb-1
                                        text-cream-400
                                    `}
                                    >
                                        {flashTitle}
                                    </h3>
                                )}
                                <div className='text-sm text-cream-400/80 break-words'>
                                    <Code>{flash.message}</Code>
                                </div>
                            </div>
                        </div>
                    </Fragment>
                );
            })}
        </div>
    ) : null;
};

export default FlashMessageRender;
