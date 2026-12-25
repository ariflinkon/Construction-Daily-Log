import { usePage } from '@inertiajs/react';
import type { Shared } from '@/types';

/** The sign of the software: the icon of Branding, or the built-in one in the colours of Branding. */
export function Mark({ className = 'size-10', title }: { className?: string; title?: string }) {
    const { brand } = usePage<Shared>().props;
    const named = { role: title ? 'img' : undefined, 'aria-label': title, 'aria-hidden': title ? undefined : true } as const;

    if (brand.icon) {
        return <img src={brand.icon} alt="" className={`shrink-0 object-contain ${className}`} {...named} />;
    }

    return (
        <svg viewBox="0 0 40 40" className={`shrink-0 ${className}`} {...named}>
            <rect width="40" height="40" rx="11" fill="var(--mark-main, #2A4E45)" />
            <path d="M12 11 L28 29" stroke="#fff" strokeWidth="4.2" strokeLinecap="round" />
            <path
                d="M28 11 C 22 17, 19 20, 15.5 24.5 C 13.6 27, 14.6 30.2, 17.6 29.6"
                fill="none"
                stroke="var(--mark-accent, #D8FF85)"
                strokeWidth="4.2"
                strokeLinecap="round"
            />
        </svg>
    );
}

/** The logo of Branding for this background, or the sign with the name. */
export function Brand({ ground }: { ground: 'light' | 'dark' }) {
    const { brand } = usePage<Shared>().props;
    const logo = ground === 'dark' ? brand.dark : brand.light;

    return logo ? (
        <img src={logo} alt={brand.name} className="h-10 max-w-48 object-contain object-left" />
    ) : (
        <span className="inline-flex items-center gap-3">
            <Mark />
            <span className="font-display text-lg leading-tight font-bold tracking-tight">{brand.name}</span>
        </span>
    );
}
