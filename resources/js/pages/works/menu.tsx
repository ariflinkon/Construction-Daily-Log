import { Head, usePage } from '@inertiajs/react';
import { ExternalLink, LogOut } from 'lucide-react';
import { useState } from 'react';
import { bookRows, Group, reportRows, type Row, Rows, Tiles, toolRows } from '@/components/menu';
import { Button, ButtonAnchor, Empty, Title } from '@/components/ui';
import { signOut } from '@/layouts/app';
import { LanguageButton } from '@/layouts/shared';
import { useText } from '@/lib/i18n';
import { useMenu } from '@/lib/menu';
import type { Area, FigureName } from '@/lib/works';
import type { Shared } from '@/types';

const plain = (text: string) => text.normalize('NFC').toLowerCase();

/** Every page of the app in one place. Typing a word finds a book or a report wherever it is. */
export default function MenuPage({ areas, figures }: { areas: Area[]; figures: FigureName[] }) {
    const { t } = useText();
    const { company, site } = usePage<Shared>().props;
    const menu = useMenu();
    const [words, setWords] = useState('');
    const writable = !['read_only', 'suspended'].includes(company!.access.state);
    const asked = plain(words.trim());
    const all: Row[] = [
        ...toolRows([...menu.first, menu.projects, ...menu.subjects]),
        ...areas.flatMap((area) => [
            ...toolRows(menu.tools(area.area)),
            ...bookRows(area, writable).map((row) => ({ ...row, note: area.label })),
        ]),
        ...reportRows(figures.filter((one) => !['overview', 'project'].includes(one.name))),
        ...toolRows([...menu.last, ...menu.office]),
    ];
    const found = asked === '' ? [] : all.filter((row) => plain(`${row.name} ${row.note ?? ''}`).includes(asked));

    return (
        <>
            <Head title={t('menu.all')} />
            <Title>{t('menu.all')}</Title>
            <label className="mb-6 block">
                <span className="sr-only">{t('menu.search')}</span>
                <input
                    type="search"
                    className="field"
                    placeholder={t('menu.search')}
                    value={words}
                    onChange={(event) => setWords(event.target.value)}
                />
            </label>
            <p role="status" className={asked === '' ? 'sr-only' : 'mb-3 text-soft'}>
                {asked !== '' && found.length > 0 && t('menu.found', { n: found.length })}
            </p>
            {asked !== '' ? (
                found.length > 0 ? (
                    <Rows rows={found} />
                ) : (
                    <Empty title={t('works.nothing_found')} />
                )
            ) : (
                <>
                    <Group title={t('menu.main')}>
                        <Tiles places={[...menu.first, menu.projects, ...menu.subjects, ...menu.last]} />
                    </Group>
                    <Group title={t('menu.office')}>
                        <Rows rows={toolRows(menu.office)} />
                    </Group>
                    <div className="flex flex-wrap items-center gap-2 lg:hidden">
                        <LanguageButton />
                        <ButtonAnchor look="plain" href={`${site}/account`}>
                            <ExternalLink className="size-5" aria-hidden />
                            {t('nav.account')}
                        </ButtonAnchor>
                        <Button look="plain" onClick={() => void signOut()}>
                            <LogOut className="size-5" aria-hidden />
                            {t('nav.logout')}
                        </Button>
                    </div>
                </>
            )}
        </>
    );
}
