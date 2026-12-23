import { BellRing } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button, Notice, Section } from '@/components/ui';
import { useAct } from '@/lib/act';
import { api, ApiError } from '@/lib/api';
import { useText } from '@/lib/i18n';

const plain = (buffer: ArrayBuffer | null): string =>
    btoa(String.fromCharCode(...new Uint8Array(buffer ?? new ArrayBuffer(0))))
        .replaceAll('+', '-')
        .replaceAll('/', '_')
        .replace(/=+$/, '');

/** The key of the server as bytes. */
export function keyBytes(key: string): Uint8Array<ArrayBuffer> {
    const text = atob(key.replaceAll('-', '+').replaceAll('_', '/'));

    return Uint8Array.from(text, (letter) => letter.charCodeAt(0));
}

/** News on this phone or computer, also when the app is closed. */
export function PushSwitch() {
    const { t } = useText();
    const [state, setState] = useState<'unknown' | 'no' | 'off' | 'on' | 'denied'>('unknown');
    const { act, busy, problem } = useAct();
    useEffect(() => {
        if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
            setState('no');

            return;
        }
        if (Notification.permission === 'denied') {
            setState('denied');

            return;
        }
        void navigator.serviceWorker.getRegistration().then(async (worker) => {
            // Without a permission there is no subscription, and asking for one can hold up Safari's whole page.
            const on = worker && Notification.permission === 'granted' && (await worker.pushManager.getSubscription());
            setState(!worker ? 'no' : on ? 'on' : 'off');
        });
    }, []);
    const turnOn = () =>
        act('on', async () => {
            if ((await Notification.requestPermission()) !== 'granted') {
                setState('denied');

                return;
            }
            const worker = await navigator.serviceWorker.ready;
            const { public_key } = await api<{ public_key: string }>('GET', 'push-key');
            let device;
            try {
                device = await worker.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(public_key) });
            } catch {
                throw new ApiError('PUSH', 0, 'এই ব্রাউজারে নোটিফিকেশন চালু করা গেল না।', 'This browser could not turn on notifications.');
            }
            await api('POST', 'push-devices', {
                body: { endpoint: device.endpoint, p256dh: plain(device.getKey('p256dh')), auth: plain(device.getKey('auth')) },
            });
            setState('on');
        });
    const turnOff = () =>
        act('off', async () => {
            const worker = await navigator.serviceWorker.ready;
            const device = await worker.pushManager.getSubscription();
            if (device) {
                await api('DELETE', 'push-devices', { body: { endpoint: device.endpoint } });
                await device.unsubscribe();
            }
            setState('off');
        });

    return (
        <Section title={t('push.title')} note={t('push.note')}>
            <div className="sheet grid justify-items-start gap-3 p-5">
                {state === 'no' && <p className="text-soft">{t('push.cannot')}</p>}
                {state === 'denied' && <p className="text-soft">{t('push.denied')}</p>}
                {state === 'on' && <p className="font-medium text-good">{t('push.is_on')}</p>}
                {(state === 'on' || state === 'off') && (
                    <Button
                        look={state === 'on' ? 'plain' : 'main'}
                        disabled={busy !== null}
                        onClick={() => void (state === 'on' ? turnOff() : turnOn())}
                    >
                        <BellRing className="size-5" aria-hidden />
                        {t(state === 'on' ? 'push.off' : 'push.on')}
                    </Button>
                )}
                {problem && <Notice tone="stop">{problem}</Notice>}
            </div>
        </Section>
    );
}
