import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { Button, Notice } from '@/components/ui';
import { post, useAct } from '@/lib/act';
import { useText } from '@/lib/i18n';

interface Props {
    desktop: boolean;
    companies: { id: string; name: string }[];
    current: string | null;
    request: Record<string, string>;
}

/** An app asks to be let in. It never sees a password. */
export default function Authorize({ desktop, companies, current, request }: Props) {
    const { t } = useText();
    const [company, setCompany] = useState(current ?? '');
    const { act, busy, problem } = useAct();

    return (
        <>
            <Head title={t('authorize.title')} />
            <h1 className="text-2xl font-bold">{t(desktop ? 'authorize.desktop' : 'authorize.phone')}</h1>
            <p className="mt-2 mb-6">{t('authorize.text')}</p>
            {companies.length === 0 ? (
                <Notice tone="gap">{t('authorize.no_company')}</Notice>
            ) : (
                <div className="grid justify-items-start gap-5">
                    <label className="w-full max-w-md">
                        <span className="mb-1 block font-medium">{t('nav.company')}</span>
                        <select className="field" value={company} onChange={(event) => setCompany(event.target.value)}>
                            {companies.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </select>
                    </label>
                    <Button
                        disabled={busy !== null}
                        onClick={() => void act('allow', () => post('/app/authorize', { ...request, company }))}
                    >
                        {t('authorize.allow')}
                    </Button>
                </div>
            )}
            <p className="mt-6 text-soft">{t('authorize.not_you')}</p>
            {problem && (
                <Notice tone="stop" className="mt-4">
                    {problem}
                </Notice>
            )}
        </>
    );
}
