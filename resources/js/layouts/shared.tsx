import { router, usePage } from '@inertiajs/react';
import { Moon, Sun } from 'lucide-react';
import { useState } from 'react';
import { Notice } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Shared } from '@/types';

/** The mark of geckox.net with the name of this tool. */
export function Brand() {
    return (
        <span className="inline-flex items-center gap-3">
            <svg viewBox="0 0 40 40" className="size-10 shrink-0" aria-hidden>
                <rect width="40" height="40" rx="11" fill="#2A4E45" />
                <path d="M12 11 L28 29" stroke="#fff" strokeWidth="4.2" strokeLinecap="round" />
                <path
                    d="M28 11 C 22 17, 19 20, 15.5 24.5 C 13.6 27, 14.6 30.2, 17.6 29.6"
                    fill="none"
                    stroke="#D8FF85"
                    strokeWidth="4.2"
                    strokeLinecap="round"
                />
            </svg>
            <span className="grid font-display leading-tight">
                <span className="text-xl font-bold tracking-tight">
                    Gecko<span className="text-lime">X</span>
                </span>
                <span className="text-sm opacity-80">Site Log</span>
            </span>
        </span>
    );
}

export function LanguageButton() {
    const { locale } = useText();

    return (
        <button
            type="button"
            lang={locale === 'bn' ? 'en' : 'bn'}
            onClick={() => router.post(to('/language'), { locale: locale === 'bn' ? 'en' : 'bn' }, { preserveScroll: true })}
            className="min-h-11 rounded-lg px-3 font-medium hover:bg-current/10"
        >
            {locale === 'bn' ? 'English' : 'বাংলা'}
        </button>
    );
}

export function ThemeButton() {
    const { t } = useText();
    const [dark, setDark] = useState(() => document.documentElement.classList.contains('dark'));
    const Icon = dark ? Sun : Moon;

    function change() {
        document.documentElement.classList.toggle('dark', !dark);
        document.cookie = `appearance=${dark ? 'light' : 'dark'};path=${to('') || '/'};max-age=31536000;samesite=lax`;
        setDark(!dark);
    }

    return (
        <button
            type="button"
            onClick={change}
            aria-label={t(dark ? 'theme.light' : 'theme.dark')}
            className="inline-flex size-11 items-center justify-center rounded-lg hover:bg-current/10"
        >
            <Icon className="size-5" aria-hidden />
        </button>
    );
}

export function Flash() {
    const { flash } = usePage<Shared>().props;

    return (
        <>
            {flash?.error && (
                <Notice tone="stop" className="mb-5">
                    {flash.error}
                </Notice>
            )}
            {flash?.success && (
                <Notice tone="good" className="mb-5">
                    {flash.success}
                </Notice>
            )}
        </>
    );
}
