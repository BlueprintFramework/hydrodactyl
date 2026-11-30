import { useState } from 'react';
import { toast } from 'sonner';
import { errorToMessage, parseValidationErrors } from '@/api/admin/errors';
import { createNodeAllocations } from '@/api/admin/nodes';
import { Field } from '@/components/admin/Field';
import { Dialog } from '@/components/elements/dialog';
import { Input } from '@/components/elements/inputs';
import { Button } from '@/components/ui/button';
import { useTranslation } from '@/i18n/I18nProvider';

interface CreateAllocationModalProps {
    nodeId: string;
    ips: string[];
    onClose: () => void;
    onCreated: (allocation: { ip: string; port?: number }) => void;
}

const parsePorts = (value: string): string[] =>
    value
        .split(/[\s,]+/)
        .map((port) => port.trim())
        .filter(Boolean);

const CreateAllocationModal = ({ nodeId, ips, onClose, onCreated }: CreateAllocationModalProps) => {
    const { t } = useTranslation();

    const [ip, setIp] = useState(ips[0] ?? '');
    const [alias, setAlias] = useState('');
    const [ports, setPorts] = useState('');
    const [submitting, setSubmitting] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const parsedPorts = parsePorts(ports);
    const canSubmit = ip.trim() !== '' && parsedPorts.length > 0 && !submitting;

    const submit = async () => {
        if (!canSubmit) {
            return;
        }

        setSubmitting(true);
        setErrors({});

        try {
            await createNodeAllocations(nodeId, {
                allocation_ip: ip.trim(),
                allocation_alias: alias,
                allocation_ports: parsedPorts,
            });

            const firstPort = Number.parseInt(parsedPorts[0]?.split('-')[0] ?? '', 10);

            toast.success(t('admin.nodes.allocations_added'));
            onCreated({ ip: ip.trim(), port: Number.isNaN(firstPort) ? undefined : firstPort });
        } catch (error) {
            setErrors(parseValidationErrors(error));
            toast.error(errorToMessage(error, t('admin.nodes.allocations_add_failed')));
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <Dialog
            open
            onClose={onClose}
            title={t('admin.servers.new_allocation_title')}
            description={t('admin.servers.new_allocation_description')}
        >
            <div className='mt-4 space-y-4'>
                <Field label={t('admin.nodes.ip_address')} error={errors.allocation_ip}>
                    <Input.Text
                        list='create-server-allocation-ips'
                        value={ip}
                        placeholder='192.168.1.1'
                        onChange={(event) => setIp(event.target.value)}
                    />
                    <datalist id='create-server-allocation-ips'>
                        {ips.map((value) => (
                            <option key={value} value={value} />
                        ))}
                    </datalist>
                </Field>
                <Field
                    label={t('admin.nodes.ip_alias')}
                    error={errors.allocation_alias}
                    hint={t('admin.nodes.ip_alias_hint')}
                >
                    <Input.Text value={alias} placeholder='alias' onChange={(event) => setAlias(event.target.value)} />
                </Field>
                <Field
                    label={t('admin.nodes.ports')}
                    error={errors.allocation_ports ?? errors['allocation_ports.0']}
                    hint={t('admin.nodes.ports_hint')}
                >
                    <Input.Text
                        value={ports}
                        placeholder='25565, 25566, 3000-3010'
                        onChange={(event) => setPorts(event.target.value)}
                    />
                </Field>
            </div>
            <Dialog.Footer>
                <Button type='button' variant='secondary' onClick={onClose}>
                    {t('common.cancel')}
                </Button>
                <Button type='button' onClick={submit} disabled={!canSubmit}>
                    {t('admin.servers.new_allocation_submit')}
                </Button>
            </Dialog.Footer>
        </Dialog>
    );
};

export default CreateAllocationModal;
