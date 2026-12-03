import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { toast } from 'sonner';
import {
    type AdminDatabaseHostDetail,
    type DatabaseHostValues,
    deleteDatabaseHost,
    updateDatabaseHost,
} from '@/api/admin/databaseHosts';
import { errorToMessage, parseValidationErrors } from '@/api/admin/errors';
import { useDatabaseHost, useDatabaseHostOptions } from '@/api/admin/useDatabaseHosts';
import { Field } from '@/components/admin/Field';
import Dropdown from '@/components/elements/Dropdown';
import { Dialog } from '@/components/elements/dialog';
import { Input } from '@/components/elements/inputs';
import { MainPageHeader } from '@/components/elements/MainPageHeader';
import PageContentBlock from '@/components/elements/PageContentBlock';
import Spinner from '@/components/elements/Spinner';
import PaginationFooter from '@/components/elements/table/PaginationFooter';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/i18n/I18nProvider';

const cardClass = 'flex flex-col gap-4 rounded-xl border border-mocha-400 bg-mocha-500 p-4';

const DatabaseHostDetails = ({
    host,
    onSaved,
    onPageSelect,
}: {
    host: AdminDatabaseHostDetail;
    onSaved: () => Promise<unknown>;
    onPageSelect: (page: number) => void;
}) => {
    const { t } = useTranslation();
    const navigate = useNavigate();
    const { data: options } = useDatabaseHostOptions();
    const [values, setValues] = useState<DatabaseHostValues>({
        name: host.name,
        host: host.host,
        port: String(host.port),
        username: host.username,
        password: '',
        node_id: host.node_id ? String(host.node_id) : '',
    });
    const [submitting, setSubmitting] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const [confirmDelete, setConfirmDelete] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const set = <K extends keyof DatabaseHostValues>(key: K, value: DatabaseHostValues[K]) =>
        setValues((current) => ({ ...current, [key]: value }));

    const nodeOptions = [
        { value: '', label: t('ui.common.none') },
        ...(options?.nodes ?? []).map((node) => ({
            value: String(node.id),
            label: node.name,
            description: node.location,
        })),
    ];

    const save = async () => {
        setSubmitting(true);
        setErrors({});

        try {
            await updateDatabaseHost(host.id, values);
            await onSaved();
            set('password', '');
            toast.success(t('ui.admin.databases.updated'));
        } catch (error) {
            setErrors(parseValidationErrors(error));
            toast.error(errorToMessage(error, t('ui.admin.databases.update_failed')));
        } finally {
            setSubmitting(false);
        }
    };

    const remove = async () => {
        setDeleting(true);

        try {
            await deleteDatabaseHost(host.id);
            toast.success(t('ui.admin.databases.deleted'));
            navigate('/databases');
        } catch (error) {
            toast.error(errorToMessage(error, t('ui.admin.databases.delete_failed')));
            setDeleting(false);
            setConfirmDelete(false);
        }
    };

    return (
        <div className='flex flex-col gap-4'>
            <div className='grid grid-cols-1 gap-4 lg:grid-cols-2'>
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        void save();
                    }}
                    className={cardClass}
                >
                    <h2 className='text-sm font-semibold text-cream-50'>{t('ui.admin.databases.details')}</h2>

                    <Field label={t('ui.admin.common.name')} error={errors.name}>
                        <Input.Text value={values.name} onChange={(event) => set('name', event.target.value)} />
                    </Field>

                    <div className='grid grid-cols-1 gap-4 sm:grid-cols-3'>
                        <div className='sm:col-span-2'>
                            <Field
                                label={t('ui.admin.databases.host')}
                                error={errors.host}
                                hint={t('ui.admin.databases.host_hint_short')}
                            >
                                <Input.Text value={values.host} onChange={(event) => set('host', event.target.value)} />
                            </Field>
                        </div>
                        <Field
                            label={t('ui.admin.databases.port')}
                            error={errors.port}
                            hint={t('ui.admin.databases.port_hint')}
                        >
                            <Input.Text
                                type='number'
                                value={values.port}
                                onChange={(event) => set('port', event.target.value)}
                            />
                        </Field>
                    </div>

                    <div className='grid grid-cols-1 gap-4 sm:grid-cols-2'>
                        <Field label={t('ui.admin.common.username')} error={errors.username}>
                            <Input.Text
                                value={values.username}
                                onChange={(event) => set('username', event.target.value)}
                            />
                        </Field>
                        <Field
                            label={t('ui.admin.common.password')}
                            error={errors.password}
                            hint={t('ui.admin.databases.password_keep_hint')}
                        >
                            <Input.Text
                                type='password'
                                value={values.password}
                                onChange={(event) => set('password', event.target.value)}
                            />
                        </Field>
                    </div>

                    <Field
                        label={t('ui.admin.databases.linked_node')}
                        error={errors.node_id}
                        hint={t('ui.admin.databases.linked_node_hint')}
                    >
                        <Dropdown
                            value={values.node_id}
                            onChange={(value) => set('node_id', value)}
                            options={nodeOptions}
                            placeholder={t('ui.common.none')}
                        />
                    </Field>

                    <div className='flex justify-end'>
                        <Button type='submit' disabled={submitting}>
                            {t('ui.common.save')}
                        </Button>
                    </div>
                </form>

                <div className={cardClass}>
                    <h2 className='text-sm font-semibold text-cream-50'>{t('ui.admin.databases.connection')}</h2>

                    <dl className='grid grid-cols-1 gap-x-4 gap-y-2 text-sm sm:grid-cols-2'>
                        <dt className='text-cream-400/60'>{t('ui.admin.common.address')}</dt>
                        <dd className='font-mono text-cream-100'>
                            {host.host}:{host.port}
                        </dd>
                        <dt className='text-cream-400/60'>{t('ui.admin.common.username')}</dt>
                        <dd className='text-cream-100'>{host.username}</dd>
                        <dt className='text-cream-400/60'>{t('ui.admin.databases.databases')}</dt>
                        <dd className='text-cream-100'>{host.databases.pagination.total}</dd>
                    </dl>

                    <p className='text-xs text-brand-400'>
                        {t('ui.admin.databases.grant_notice_prefix')}{' '}
                        <code className='font-mono'>WITH GRANT OPTION</code>{' '}
                        {t('ui.admin.databases.grant_notice_suffix')}
                    </p>
                </div>
            </div>

            <div className='overflow-hidden rounded-xl border border-mocha-400'>
                <div className='border-b border-mocha-400 px-4 py-3'>
                    <h2 className='text-sm font-semibold text-cream-50'>{t('ui.admin.databases.databases')}</h2>
                </div>
                <div className='overflow-x-auto'>
                    <table className='w-full text-sm'>
                        <thead className='text-left text-xs uppercase tracking-wide text-cream-400/60'>
                            <tr className='border-b border-mocha-400'>
                                <th className='px-4 py-3'>{t('ui.common.server')}</th>
                                <th className='px-4 py-3'>{t('ui.admin.databases.database_name')}</th>
                                <th className='px-4 py-3'>{t('ui.admin.common.username')}</th>
                                <th className='px-4 py-3'>{t('ui.admin.databases.connections_from')}</th>
                                <th className='px-4 py-3'>{t('ui.admin.databases.max_connections')}</th>
                                <th className='px-4 py-3' />
                            </tr>
                        </thead>
                        <tbody>
                            {host.databases.items.map((database) => (
                                <tr key={database.id} className='border-b border-mocha-400/40'>
                                    <td className='px-4 py-3'>
                                        {database.server ? (
                                            <Link
                                                to={`/servers/${database.server.id}`}
                                                className='text-cream-50 hover:text-hydro-400'
                                            >
                                                {database.server.name}
                                            </Link>
                                        ) : (
                                            <span className='text-cream-400/50'>—</span>
                                        )}
                                    </td>
                                    <td className='px-4 py-3 font-mono text-cream-400/70'>{database.database}</td>
                                    <td className='px-4 py-3 text-cream-400/70'>{database.username}</td>
                                    <td className='px-4 py-3 font-mono text-cream-400/70'>{database.remote}</td>
                                    <td className='px-4 py-3 text-cream-100'>
                                        {database.max_connections ?? t('ui.admin.databases.unlimited')}
                                    </td>
                                    <td className='px-4 py-3 text-right'>
                                        {database.server && (
                                            <Button asChild size='sm' variant='secondary'>
                                                <Link to={`/servers/${database.server.id}/database`}>
                                                    {t('ui.admin.common.manage')}
                                                </Link>
                                            </Button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                            {host.databases.items.length === 0 && (
                                <tr>
                                    <td colSpan={6} className='px-4 py-6 text-center text-cream-400/50'>
                                        {t('ui.admin.databases.no_databases')}
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
                {host.databases.pagination.total > 0 && (
                    <div className='px-4'>
                        <PaginationFooter pagination={host.databases.pagination} onPageSelect={onPageSelect} />
                    </div>
                )}
            </div>

            <div className='rounded-xl border border-brand-400/40 bg-brand-400/5 p-4'>
                <h2 className='text-sm font-semibold text-brand-400'>{t('ui.admin.databases.delete')}</h2>
                <p className='mt-1 text-sm text-cream-400/70'>{t('ui.admin.databases.delete_description')}</p>
                <Button
                    variant='attention'
                    className='mt-3'
                    disabled={host.databases.pagination.total > 0}
                    onClick={() => setConfirmDelete(true)}
                >
                    {t('ui.admin.databases.delete')}
                </Button>
            </div>

            <Dialog.Confirm
                open={confirmDelete}
                title={t('ui.admin.databases.delete')}
                confirm={t('ui.common.delete')}
                loading={deleting}
                onClose={() => setConfirmDelete(false)}
                onConfirmed={remove}
            >
                {t('ui.admin.databases.delete_confirm')}
            </Dialog.Confirm>
        </div>
    );
};

const DatabaseHostViewContainer = () => {
    const { t } = useTranslation();
    const { id } = useParams<'id'>();
    const [page, setPage] = useState(1);
    const { data: host, error, isLoading, mutate } = useDatabaseHost(id, page);

    if (isLoading) {
        return (
            <div className='flex min-h-[60vh] items-center justify-center'>
                <Spinner centered size={Spinner.Size.LARGE} />
            </div>
        );
    }

    if (error || !host) {
        return (
            <PageContentBlock title={t('ui.admin.databases.title_singular')}>
                <div className='rounded-xl border border-mocha-400 bg-mocha-500 p-8 text-center text-sm text-cream-400/60'>
                    {t('ui.admin.databases.not_found')}
                </div>
            </PageContentBlock>
        );
    }

    return (
        <PageContentBlock title={host.name}>
            <MainPageHeader direction='column' title={host.name}>
                <p className='text-sm text-neutral-400'>{t('ui.admin.databases.view_description')}</p>
            </MainPageHeader>

            <DatabaseHostDetails key={host.id} host={host} onSaved={mutate} onPageSelect={setPage} />
        </PageContentBlock>
    );
};

export default DatabaseHostViewContainer;
