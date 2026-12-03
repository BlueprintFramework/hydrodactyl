import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { toast } from 'sonner';
import { errorToMessage, parseValidationErrors } from '@/api/admin/errors';
import { createNode, type NodeValues } from '@/api/admin/nodes';
import { useNodeOptions } from '@/api/admin/useNodes';
import { MainPageHeader } from '@/components/elements/MainPageHeader';
import PageContentBlock from '@/components/elements/PageContentBlock';
import Spinner from '@/components/elements/Spinner';
import { useTranslation } from '@/i18n/I18nProvider';
import NodeForm, { emptyNodeValues } from './NodeForm';

const NodeCreateContainer = () => {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const { data: options } = useNodeOptions();
    const [submitting, setSubmitting] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    if (!options) {
        return (
            <div className='flex items-center justify-center min-h-[60vh]'>
                <Spinner centered size={Spinner.Size.LARGE} />
            </div>
        );
    }

    const submit = async (values: NodeValues) => {
        setSubmitting(true);
        setErrors({});

        try {
            const node = await createNode(values);
            toast.success(t('ui.admin.nodes.created'));
            navigate(`/nodes/${node.id}`);
        } catch (error) {
            setErrors(parseValidationErrors(error));
            toast.error(errorToMessage(error, t('ui.admin.nodes.create_failed')));
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <PageContentBlock title={t('ui.admin.nodes.create')}>
            <MainPageHeader direction='column' title={t('ui.admin.nodes.create')}>
                <p className='text-sm text-neutral-400'>{t('ui.admin.nodes.create_description')}</p>
            </MainPageHeader>

            <NodeForm
                options={options}
                initialValues={emptyNodeValues}
                submitLabel={t('ui.admin.nodes.create')}
                submitting={submitting}
                errors={errors}
                onSubmit={submit}
                onCancel={() => navigate('/nodes')}
            />
        </PageContentBlock>
    );
};

export default NodeCreateContainer;
