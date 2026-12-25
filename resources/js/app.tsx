import { createInertiaApp } from '@inertiajs/react';
import AppLayout from '@/layouts/app';
import PlainLayout from '@/layouts/plain';
import { to } from '@/lib/path';

const PLAIN = ['error', 'sign-in-problem', 'invitation', 'authorize'];

const appTitle = document.querySelector<HTMLMetaElement>('meta[name="app-title"]')?.content ?? '';

void createInertiaApp({
    title: (title) => (title ? `${title} · ${appTitle}` : appTitle),
    layout: (name) => (PLAIN.includes(name) ? PlainLayout : AppLayout),
    strictMode: true,
    progress: { color: 'var(--gecko)' },
});

// Opens the app without a network. A development server changes its files all the time, so it is left out there.
if (import.meta.env.PROD && 'serviceWorker' in navigator) {
    void navigator.serviceWorker.register(to('/worker.js'), { scope: `${to('')}/` }).catch(() => undefined);
}
