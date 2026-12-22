import { createInertiaApp } from '@inertiajs/react';
import AppLayout from '@/layouts/app';
import PlainLayout from '@/layouts/plain';
import { to } from '@/lib/path';

const PLAIN = ['error', 'sign-in-problem', 'start', 'no-plan', 'invitation', 'authorize'];

void createInertiaApp({
    title: (title) => (title ? `${title} · Site Log` : 'GeckoX Site Log'),
    layout: (name) => (PLAIN.includes(name) ? PlainLayout : AppLayout),
    strictMode: true,
    progress: { color: '#3F8F6C' },
});

// Opens the app without a network. A development server changes its files all the time, so it is left out there.
if (import.meta.env.PROD && 'serviceWorker' in navigator) {
    void navigator.serviceWorker.register(to('/worker.js'), { scope: `${to('')}/` }).catch(() => undefined);
}
