import { Head } from '@inertiajs/react';
import { Voices } from '@/components/media';
import { Rows } from '@/components/rows';
import { ButtonLink, Notice, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import { usePlayer } from '@/lib/player';
import { Day } from '@/pages/logs/show';
import type { Lists, Log } from '@/types';

/** What a finished log looks like. Everything on it is marked as an example. */
export default function Sample({ log, lists }: { log: Log; lists: Lists }) {
    const { t, project, date } = useText();
    const player = usePlayer();
    const none = async () => undefined;

    return (
        <>
            <Head title={t('nav.sample')} />
            <Title
                note={`${project(log.project)}, ${date(log.date)}`}
                actions={<ButtonLink href={to('/logs/new')}>{t('today.new_log')}</ButtonLink>}
            >
                {t('nav.sample')}
            </Title>
            <Notice tone="gap" className="mb-6">
                <strong>{t('sample.mark')}</strong> {t('sample.text')}
            </Notice>
            <Day log={log} />
            <Rows log={log} lists={lists} player={player} editable={false} busy={false} change={none} save={none} />
            <Voices log={log} player={player} editable={false} save={none} />
        </>
    );
}
