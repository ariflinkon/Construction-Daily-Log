import { Link, router, usePage } from '@inertiajs/react';
import { Bell, ChevronLeft, ExternalLink, LayoutGrid, LogOut } from 'lucide-react';
import { type PropsWithChildren, useEffect, useState } from 'react';
import { Outbox } from '@/components/outbox';
import { Notice } from '@/components/ui';
import { Brand } from '@/components/brand';
import { Flash, LanguageButton, ThemeButton } from '@/layouts/shared';
import { useText } from '@/lib/i18n';
import { areaOf, type Place, useMenu } from '@/lib/menu';
import { ownerOf } from '@/lib/owner';
import { to } from '@/lib/path';
import { sendFor } from '@/lib/sender';
import type { Shared } from '@/types';

/** Pages kept for use without a network hold this person's data, so they go when the person goes. */
export async function signOut(): Promise<void> {
    await caches?.delete('sitelog-pages').catch(() => false);
    router.post(to('/logout'));
}

/** The customer's own place. It has no part of the website's menu or footer. */
export default function AppLayout({ children }: PropsWithChildren) {
    const { props, url } = usePage<Shared & { area?: string | null }>();
    const { t, num, locale, date } = useText();
    const [online, setOnline] = useState(true);
    const { company, unread, announcement, me, site } = props;
    const owner = ownerOf(props);
    const canWrite = company?.rights['logs.write'] ?? false;
    const menu = useMenu();
    const here = url.split('?')[0];
    const active = (href: string): boolean => here.startsWith(to(href));
    // A book, a report or a tool lights up its subject, and shows the way back to it.
    const area = props.area ?? areaOf(here.slice(to('').length));
    const subject = active('/areas/') ? undefined : menu.subjects.find((one) => one.area === area);
    const lit = (one: Place): boolean => active(one.href) || (one.area !== undefined && one.area === subject?.area);
    const state = company?.access.state;

    useEffect(() => (owner && canWrite ? sendFor(owner) : undefined), [owner, canWrite]);
    useEffect(() => {
        const look = () => setOnline(navigator.onLine);
        look();
        window.addEventListener('online', look);
        window.addEventListener('offline', look);

        return () => {
            window.removeEventListener('online', look);
            window.removeEventListener('offline', look);
        };
    }, []);

    const entry = (one: Place) => (
        <Link
            key={one.href}
            href={to(one.href)}
            aria-current={lit(one) ? 'page' : undefined}
            className="flex min-h-10 items-center gap-3 rounded-xl px-3 py-1.5 leading-snug font-medium transition-colors hover:bg-current/10 aria-[current=page]:bg-current/15"
        >
            <one.icon className="size-5 shrink-0" aria-hidden />
            {one.label}
        </Link>
    );
    const heading = (text: string) => <p className="mt-4 mb-1 px-3 text-sm opacity-75">{text}</p>;
    const all: Place = { href: '/menu', short: t('menu.all'), label: t('menu.all'), icon: LayoutGrid, open: true };
    const companies = company && company.all.length > 1 && (
        <label className="block text-sm">
            <span className="sr-only">{t('nav.company')}</span>
            <select className="field" value={company.id} onChange={(event) => router.post(to(`/companies/${event.target.value}/open`))}>
                {company.all.map((item) => (
                    <option key={item.id} value={item.id}>
                        {item.name}
                    </option>
                ))}
            </select>
        </label>
    );
    const account = (
        <>
            <a href={`${site}/account`} className="flex min-h-11 items-center gap-3 rounded-lg px-3 hover:bg-sunk">
                <ExternalLink className="size-5" aria-hidden />
                {t('nav.account')}
            </a>
            <button
                type="button"
                onClick={() => void signOut()}
                className="flex min-h-11 w-full items-center gap-3 rounded-lg px-3 hover:bg-sunk"
            >
                <LogOut className="size-5" aria-hidden />
                {t('nav.logout')}
            </button>
        </>
    );
    const bell = (
        <Link
            href={to('/notifications')}
            aria-label={unread > 0 ? t('nav.unread', { n: unread }) : t('nav.notifications')}
            className="relative inline-flex size-11 items-center justify-center rounded-lg hover:bg-current/10"
        >
            <Bell className="size-5" aria-hidden />
            {unread > 0 && (
                <span aria-hidden className="absolute top-0.5 right-0.5 rounded-full bg-gap px-1.5 text-xs leading-5 font-bold text-sheet">
                    {num(unread > 99 ? '99+' : unread)}
                </span>
            )}
        </Link>
    );

    return (
        <div className="min-h-dvh lg:grid lg:grid-cols-[16.5rem_1fr]">
            <a href="#content" className="sr-only focus:not-sr-only focus:fixed focus:z-50 focus:bg-sheet focus:p-3">
                {t('nav.skip')}
            </a>
            <aside className="no-print deep sticky top-0 hidden h-dvh flex-col gap-1 overflow-y-auto p-4 lg:flex">
                <Link href={to('/today')} className="mb-6 rounded-lg px-2 pt-2">
                    <Brand ground="dark" />
                </Link>
                {companies && <div className="mb-4 text-ink">{companies}</div>}
                <nav className="grid gap-1" aria-label={t('nav.main')}>
                    {[...menu.first, menu.projects].map(entry)}
                    {heading(t('menu.work'))}
                    {[...menu.subjects, ...menu.last].map(entry)}
                    {heading(t('menu.office'))}
                    {menu.office.map(entry)}
                    <Link
                        href={to('/menu')}
                        className="mt-3 flex min-h-10 items-center gap-3 rounded-xl px-3 font-medium hover:bg-current/10"
                    >
                        <LayoutGrid className="size-5 shrink-0" aria-hidden />
                        {t('menu.all')}
                    </Link>
                </nav>
            </aside>

            <div className="min-w-0 pb-24 lg:pb-0">
                <header className="no-print deep flex items-center justify-between px-4 py-2.5 lg:hidden">
                    <Link href={to('/today')} className="rounded-lg">
                        <Brand ground="dark" />
                    </Link>
                    <span className="flex">
                        {bell}
                        <ThemeButton />
                    </span>
                </header>
                <header className="no-print sticky top-0 z-20 hidden items-center gap-1 border-b border-line bg-paper px-8 py-2.5 lg:flex">
                    <span className="mr-auto truncate font-semibold">{company?.name}</span>
                    <LanguageButton />
                    <ThemeButton />
                    {bell}
                    <details className="group relative">
                        <summary className="flex min-h-11 cursor-pointer list-none items-center gap-3 rounded-xl px-2 hover:bg-current/5 [&::-webkit-details-marker]:hidden">
                            <span
                                aria-hidden
                                className="grid size-9 place-items-center rounded-full bg-teal font-display font-bold text-on-teal"
                            >
                                {Array.from(me?.name ?? '')[0]}
                            </span>
                            <span className="max-w-44 truncate font-semibold">{me?.name}</span>
                        </summary>
                        <div className="sheet absolute right-0 mt-2 w-64 p-2">{account}</div>
                    </details>
                </header>
                <main id="content" className="mx-auto max-w-5xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
                    {!online && (
                        <Notice tone="gap" className="mb-5">
                            {t('offline.notice')}
                        </Notice>
                    )}
                    {(state === 'read_only' || state === 'suspended') && !active('/plan') && (
                        <Notice tone="gap" className="mb-5">
                            {t(state === 'suspended' ? 'access.suspended' : 'access.read_only')}{' '}
                            {state === 'read_only' && (
                                <Link className="link" href={to('/plan')}>
                                    {t('access.see_plan')}
                                </Link>
                            )}
                        </Notice>
                    )}
                    {state === 'grace' && (
                        <Notice tone="gap" className="mb-5">
                            {t('access.grace', { date: company?.access.grace_until ? date(company.access.grace_until) : '' })}
                        </Notice>
                    )}
                    {company?.deleting && (
                        <Notice tone="stop" className="mb-5">
                            {t('access.deleting')}
                        </Notice>
                    )}
                    {announcement && active('/today') && (
                        <Notice className="mb-5">{locale === 'en' ? announcement.text_en : announcement.text_bn}</Notice>
                    )}
                    <Flash />
                    {active('/menu') && companies && <div className="mb-5 lg:hidden">{companies}</div>}
                    {owner && canWrite && !active('/logs/new') && <Outbox owner={owner} />}
                    {subject && (
                        <Link
                            href={to(subject.href)}
                            className="no-print -mt-2 mb-2 inline-flex min-h-11 items-center gap-1 font-medium text-teal hover:underline"
                        >
                            <ChevronLeft className="size-4" aria-hidden />
                            {subject.label}
                        </Link>
                    )}
                    {children}
                </main>
            </div>

            <nav
                className="no-print fixed inset-x-0 bottom-0 z-20 flex border-t border-line bg-sheet pb-[env(safe-area-inset-bottom)] lg:hidden"
                aria-label={t('nav.main')}
            >
                {[...menu.bar, all].map((one) => (
                    <Link
                        key={one.href}
                        href={to(one.href)}
                        aria-current={lit(one) ? 'page' : undefined}
                        className="flex min-h-15 min-w-0 flex-1 flex-col items-center justify-center gap-0.5 text-xs font-medium text-soft aria-[current=page]:font-bold aria-[current=page]:text-teal"
                    >
                        <one.icon className="size-5" aria-hidden />
                        {one.short}
                    </Link>
                ))}
            </nav>
        </div>
    );
}
