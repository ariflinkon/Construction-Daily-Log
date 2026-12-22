import { Head, Link } from '@inertiajs/react';
import { Button, Empty, Title } from '@/components/ui';
import { refresh, useAct } from '@/lib/act';
import { api } from '@/lib/api';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';

interface News {
    id: number;
    type: string;
    text_bn: string;
    text_en: string;
    log_id: string | null;
    record_id: string | null;
    read_at: string | null;
    created_at: string;
}

export default function Notifications({ items }: { items: News[] }) {
    const { t, locale, num, time } = useText();
    const { act, busy } = useAct();

    return (
        <>
            <Head title={t('nav.notifications')} />
            <Title
                actions={
                    items.some((item) => !item.read_at) && (
                        <Button
                            look="plain"
                            disabled={busy !== null}
                            onClick={() => void act('read', () => api('POST', 'notifications/read').then(() => refresh('items', 'unread')))}
                        >
                            {t('notifications.read_all')}
                        </Button>
                    )
                }
            >
                {t('nav.notifications')}
            </Title>
            {items.length === 0 ? (
                <Empty title={t('notifications.none')}>{t('notifications.none_note')}</Empty>
            ) : (
                <ul className="sheet divide-y divide-line">
                    {items.map((item) => {
                        const words = (
                            <>
                                <span className={`block wrap-anywhere ${item.read_at ? '' : 'font-semibold'}`}>
                                    {num(locale === 'en' ? item.text_en : item.text_bn)}
                                </span>
                                <span className="text-sm text-soft">
                                    {time(item.created_at)}
                                    {!item.read_at && `, ${t('notifications.new')}`}
                                </span>
                            </>
                        );

                        return (
                            <li key={item.id}>
                                {item.record_id || item.log_id ? (
                                    <Link
                                        href={to(item.record_id ? `/records/${item.record_id}` : `/logs/${item.log_id}`)}
                                        className="block px-4 py-3 hover:bg-sunk"
                                        onClick={() => {
                                            if (!item.read_at) {
                                                void api('POST', `notifications/${item.id}/read`).catch(() => undefined);
                                            }
                                        }}
                                    >
                                        {words}
                                    </Link>
                                ) : (
                                    <div className="px-4 py-3">{words}</div>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
        </>
    );
}
