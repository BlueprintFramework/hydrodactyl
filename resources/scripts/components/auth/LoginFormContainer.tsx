import { Form } from 'formik';
import type { PropsWithChildren } from 'react';
import { forwardRef } from 'react';

import FlashMessageRender from '@/components/FlashMessageRender';
import { useTranslation } from '@/i18n/I18nProvider';

import SecondaryLink from '../ui/secondary-link';

type Props = React.DetailedHTMLProps<React.FormHTMLAttributes<HTMLFormElement>, HTMLFormElement> & {
    title?: string;
};

const TitleSection = ({ title, subtitle }: { title?: string; subtitle?: string }) => (
    <div className='space-y-2 font-medium mb-8'>
        {title && <h2 className='text-2xl sm:text-3xl'>{title}</h2>}
        {/*{subtitle && <span className='text-primary/40'>{subtitle}</span>}*/}
        {subtitle && <span className='text-secondary'>{subtitle}</span>}
    </div>
);

const ReturnToLogin = () => {
    const { t } = useTranslation();

    return <SecondaryLink to='/auth/login'>{t('ui.auth.return_to_login')}</SecondaryLink>;
};

const LoginFormContainer = forwardRef<HTMLFormElement, PropsWithChildren<Props>>(
    ({ children, className, ...props }, ref) => (
        <Form {...props} ref={ref} noValidate className={`w-full text-sm ${className || ''}`}>
            <FlashMessageRender />
            {children}
        </Form>
    ),
);

LoginFormContainer.displayName = 'LoginFormContainer';

export { ReturnToLogin, TitleSection };
export default LoginFormContainer;
