import { usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import { Brand } from '@/components/brand';
import { Flash, LanguageButton, ThemeButton } from '@/layouts/shared';
import type { Shared } from '@/types';

/** One centred card, for the few steps outside the panel. */
export default function PlainLayout({ children }: PropsWithChildren) {
    const { site } = usePage<Shared>().props;

    return (
        <div className="deep flex min-h-dvh flex-col">
            <header className="mx-auto flex w-full max-w-3xl items-center justify-between gap-2 px-4 py-4 sm:px-6">
                <a href={site} className="min-w-0 rounded-lg">
                    <Brand ground="dark" />
                </a>
                <span className="flex">
                    <LanguageButton />
                    <ThemeButton />
                </span>
            </header>
            <main id="content" className="mx-auto w-full max-w-3xl flex-1 px-4 pt-4 pb-12 sm:px-6 sm:pt-8">
                <div className="sheet p-5 text-ink sm:p-9">
                    <Flash />
                    {children}
                </div>
            </main>
        </div>
    );
}
