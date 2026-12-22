import { Head } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { Sure } from '@/components/rows';
import { Empty, Notice, Title, Waiting } from '@/components/ui';
import { useAct } from '@/lib/act';
import { api } from '@/lib/api';
import { useText } from '@/lib/i18n';

interface Device {
    id: string;
    name: string;
    platform: string;
    app_version: string | null;
    user: { id: string; name: string };
    last_seen_at: string | null;
}

export default function Devices() {
    const { t, time, label } = useText();
    const [devices, setDevices] = useState<Device[] | null>(null);
    const { act, problem } = useAct();
    const load = useCallback(() => api<{ devices: Device[] }>('GET', 'company/devices').then((answer) => setDevices(answer.devices)), []);
    useEffect(() => void act('load', load), [act, load]);

    return (
        <>
            <Head title={t('nav.devices')} />
            <Title note={t('devices.note')}>{t('nav.devices')}</Title>
            {problem && <Notice tone="stop">{problem}</Notice>}
            {!devices && !problem && <Waiting>{t('common.loading')}</Waiting>}
            {devices?.length === 0 && <Empty title={t('devices.none')}>{t('devices.none_note')}</Empty>}
            {devices && devices.length > 0 && (
                <ul className="sheet divide-y divide-line">
                    {devices.map((device) => (
                        <li key={device.id} className="flex flex-wrap items-center gap-3 px-4 py-3">
                            <div className="min-w-0 flex-1 basis-60">
                                <p className="font-medium wrap-anywhere">{device.name}</p>
                                <p className="text-sm text-soft">
                                    {[label('platform', device.platform), device.app_version, device.user.name].filter(Boolean).join(', ')}
                                    {device.last_seen_at && `, ${t('devices.seen', { time: time(device.last_seen_at) })}`}
                                </p>
                            </div>
                            <Sure
                                label={t('devices.release')}
                                question={t('devices.release_sure', { name: device.name })}
                                onYes={async () => {
                                    await api('DELETE', `company/devices/${device.id}`);
                                    await load();
                                }}
                            />
                        </li>
                    ))}
                </ul>
            )}
        </>
    );
}
