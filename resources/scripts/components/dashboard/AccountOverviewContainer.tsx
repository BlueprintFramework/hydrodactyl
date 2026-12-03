import { useLocation } from 'react-router-dom';
import AppearanceSettings from '@/components/dashboard/AppearanceSettings';
import ConfigureTwoFactorForm from '@/components/dashboard/forms/ConfigureTwoFactorForm';
import UpdateEmailAddressForm from '@/components/dashboard/forms/UpdateEmailAddressForm';
import UpdateNameForm from '@/components/dashboard/forms/UpdateNameForm';
import UpdatePasswordForm from '@/components/dashboard/forms/UpdatePasswordForm';
import LanguageSelector from '@/components/dashboard/LanguageSelector';
import PasskeySettings from '@/components/dashboard/PasskeySettings';
import ContentBox from '@/components/elements/ContentBox';
import PageContentBlock from '@/components/elements/PageContentBlock';
import MessageBox from '@/components/MessageBox';
import { useTranslation } from '@/i18n/I18nProvider';

import Code from '../elements/Code';

const AccountOverviewContainer = () => {
    const { t } = useTranslation();
    const { state } = useLocation();
    const passkeysEnabled =
        (window as { SiteConfiguration?: { passkeys?: { enabled?: boolean } } }).SiteConfiguration?.passkeys?.enabled ??
        true;

    return (
        <PageContentBlock title={t('ui.account.overview.title')}>
            <div className='w-full h-full min-h-full flex-1 flex flex-col px-2 sm:px-0'>
                {state?.twoFactorRedirect && (
                    <div
                        className='transform-gpu skeleton-anim-2 mb-3 sm:mb-4'
                        style={{
                            animationDelay: '25ms',
                            animationTimingFunction:
                                'linear(0,0.01,0.04 1.6%,0.161 3.3%,0.816 9.4%,1.046,1.189 14.4%,1.231,1.254 17%,1.259,1.257 18.6%,1.236,1.194 22.3%,1.057 27%,0.999 29.4%,0.955 32.1%,0.942,0.935 34.9%,0.933,0.939 38.4%,1 47.3%,1.011,1.017 52.6%,1.016 56.4%,1 65.2%,0.996 70.2%,1.001 87.2%,1)',
                        }}
                    >
                        <MessageBox title={t('ui.account.overview.two_factor_required_title')} type={'error'}>
                            {t('ui.account.overview.two_factor_required_description')}
                        </MessageBox>
                    </div>
                )}

                <div className='flex flex-col w-full h-full gap-4 '>
                    <AppearanceSettings />
                    <div
                        className='transform-gpu skeleton-anim-2'
                        style={{
                            animationDelay: '45ms',
                            animationTimingFunction:
                                'linear(0,0.01,0.04 1.6%,0.161 3.3%,0.816 9.4%,1.046,1.189 14.4%,1.231,1.254 17%,1.259,1.257 18.6%,1.236,1.194 22.3%,1.057 27%,0.999 29.4%,0.955 32.1%,0.942,0.935 34.9%,0.933,0.939 38.4%,1 47.3%,1.011,1.017 52.6%,1.016 56.4%,1 65.2%,0.996 70.2%,1.001 87.2%,1)',
                        }}
                    >
                        <ContentBox title={t('ui.account.name.title')} showFlashes={'account:name'}>
                            <UpdateNameForm />
                        </ContentBox>
                    </div>

                    <div
                        className='transform-gpu skeleton-anim-2'
                        style={{
                            animationDelay: '50ms',
                            animationTimingFunction:
                                'linear(0,0.01,0.04 1.6%,0.161 3.3%,0.816 9.4%,1.046,1.189 14.4%,1.231,1.254 17%,1.259,1.257 18.6%,1.236,1.194 22.3%,1.057 27%,0.999 29.4%,0.955 32.1%,0.942,0.935 34.9%,0.933,0.939 38.4%,1 47.3%,1.011,1.017 52.6%,1.016 56.4%,1 65.2%,0.996 70.2%,1.001 87.2%,1)',
                        }}
                    >
                        <ContentBox title={t('ui.account.overview.email_title')} showFlashes={'account:email'}>
                            <UpdateEmailAddressForm />
                        </ContentBox>
                    </div>

                    <div
                        className='transform-gpu skeleton-anim-2'
                        style={{
                            animationDelay: '75ms',
                            animationTimingFunction:
                                'linear(0,0.01,0.04 1.6%,0.161 3.3%,0.816 9.4%,1.046,1.189 14.4%,1.231,1.254 17%,1.259,1.257 18.6%,1.236,1.194 22.3%,1.057 27%,0.999 29.4%,0.955 32.1%,0.942,0.935 34.9%,0.933,0.939 38.4%,1 47.3%,1.011,1.017 52.6%,1.016 56.4%,1 65.2%,0.996 70.2%,1.001 87.2%,1)',
                        }}
                    >
                        <div className='space-y-4'>
                            <ContentBox
                                title={t('ui.account.overview.password_title')}
                                showFlashes={'account:password'}
                            >
                                <UpdatePasswordForm />
                            </ContentBox>
                            <ContentBox title={t('ui.account.overview.two_factor_title')}>
                                <ConfigureTwoFactorForm />
                            </ContentBox>
                        </div>
                    </div>

                    {passkeysEnabled && (
                        <div
                            className='transform-gpu skeleton-anim-2'
                            style={{
                                animationDelay: '90ms',
                                animationTimingFunction:
                                    'linear(0,0.01,0.04 1.6%,0.161 3.3%,0.816 9.4%,1.046,1.189 14.4%,1.231,1.254 17%,1.259,1.257 18.6%,1.236,1.194 22.3%,1.057 27%,0.999 29.4%,0.955 32.1%,0.942,0.935 34.9%,0.933,0.939 38.4%,1 47.3%,1.011,1.017 52.6%,1.016 56.4%,1 65.2%,0.996 70.2%,1.001 87.2%,1)',
                            }}
                        >
                            <ContentBox title={t('ui.account.passkeys.title')} showFlashes='account:passkeys'>
                                <PasskeySettings />
                            </ContentBox>
                        </div>
                    )}

                    <div
                        className='transform-gpu skeleton-anim-2'
                        style={{
                            animationDelay: '90ms',
                            animationTimingFunction:
                                'linear(0,0.01,0.04 1.6%,0.161 3.3%,0.816 9.4%,1.046,1.189 14.4%,1.231,1.254 17%,1.259,1.257 18.6%,1.236,1.194 22.3%,1.057 27%,0.999 29.4%,0.955 32.1%,0.942,0.935 34.9%,0.933,0.939 38.4%,1 47.3%,1.011,1.017 52.6%,1.016 56.4%,1 65.2%,0.996 70.2%,1.001 87.2%,1)',
                        }}
                    >
                        <ContentBox title={t('ui.panel.language')}>
                            <p className='text-sm mb-4 text-zinc-300'>{t('ui.account.language.description')}</p>
                            <LanguageSelector />
                        </ContentBox>
                    </div>

                    <div
                        className='transform-gpu skeleton-anim-2 pb-7'
                        style={{
                            animationDelay: '100ms',
                            animationTimingFunction:
                                'linear(0,0.01,0.04 1.6%,0.161 3.3%,0.816 9.4%,1.046,1.189 14.4%,1.231,1.254 17%,1.259,1.257 18.6%,1.236,1.194 22.3%,1.057 27%,0.999 29.4%,0.955 32.1%,0.942,0.935 34.9%,0.933,0.939 38.4%,1 47.3%,1.011,1.017 52.6%,1.016 56.4%,1 65.2%,0.996 70.2%,1.001 87.2%,1)',
                        }}
                    >
                        <ContentBox title={t('ui.account.overview.version_title')}>
                            <p className='text-sm mb-4 text-zinc-300'>{t('ui.account.overview.version_description')}</p>
                            <div className='flex flex-col gap-4'>
                                <Code>
                                    {t('ui.account.overview.version_label')} {import.meta.env.VITE_HYDRODACTYL_VERSION}{' '}
                                    - {import.meta.env.VITE_BRANCH_NAME}
                                </Code>
                                <Code>
                                    {t('ui.account.overview.commit_label')}{' '}
                                    {import.meta.env.VITE_COMMIT_HASH.slice(0, 7)}
                                </Code>
                            </div>
                        </ContentBox>
                    </div>
                </div>
            </div>
        </PageContentBlock>
    );
};

export default AccountOverviewContainer;
