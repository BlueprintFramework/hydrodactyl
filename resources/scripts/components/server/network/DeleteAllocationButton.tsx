import { TrashBin } from '@gravity-ui/icons';
import { useState } from 'react';
import deleteServerAllocation from '@/api/server/network/deleteServerAllocation';
import getServerAllocations from '@/api/swr/getServerAllocations';
import { Dialog } from '@/components/elements/dialog';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/i18n/I18nProvider';
import { useFlashKey } from '@/plugins/useFlash';
import { ServerContext } from '@/state/server';

interface Props {
    allocation: number;
}

const DeleteAllocationButton = ({ allocation }: Props) => {
    const { t } = useTranslation();
    const [confirm, setConfirm] = useState(false);

    const uuid = ServerContext.useStoreState((state) => state.server.data?.uuid);
    const setServerFromState = ServerContext.useStoreActions((actions) => actions.server.setServerFromState);

    const { mutate } = getServerAllocations();
    const { clearFlashes, clearAndAddHttpError } = useFlashKey('server:network');

    const deleteAllocation = () => {
        clearFlashes();

        setConfirm(false);

        mutate((data) => data?.filter((a) => a.id !== allocation), false);
        setServerFromState((s) => ({
            ...s,
            allocations: s.allocations.filter((a) => a.id !== allocation),
        }));

        deleteServerAllocation(uuid, allocation).catch((error) => {
            clearAndAddHttpError(error);
            mutate();
        });
    };

    return (
        <>
            <Dialog.Confirm
                open={confirm}
                onClose={() => setConfirm(false)}
                title={t('ui.server.network.remove_title')}
                confirm={t('ui.common.delete')}
                onConfirmed={deleteAllocation}
            >
                {t('ui.server.network.remove_confirm')}
            </Dialog.Confirm>
            <Button variant='attention' size='sm' onClick={() => setConfirm(true)} className='flex items-center gap-2'>
                <TrashBin width={22} height={22} fill='currentColor' />
                <span className='hidden sm:inline'>{t('ui.common.delete')}</span>
            </Button>
        </>
    );
};

export default DeleteAllocationButton;
