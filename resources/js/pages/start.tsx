import { Head } from '@inertiajs/react';
import { Form } from '@/components/form';
import { post } from '@/lib/act';
import { useText } from '@/lib/i18n';

/** Three answers, then the first log. */
export default function Start({ name }: { name: string }) {
    const { t } = useText();

    return (
        <>
            <Head title={t('start.title')} />
            <h1 className="text-2xl font-bold sm:text-3xl">{t('start.hello', { name })}</h1>
            <p className="mt-1 mb-6 text-soft">{t('start.note')}</p>
            <Form
                submit={t('start.go')}
                values={{ report_language: 'bn' }}
                fields={[
                    { name: 'name', label: t('start.company'), max: 160 },
                    { name: 'project', label: t('start.project'), max: 200, hint: t('start.project_hint') },
                    {
                        name: 'report_language',
                        label: t('report.language'),
                        type: 'select',
                        options: [
                            { value: 'bn', label: t('report.bn') },
                            { value: 'en', label: t('report.en') },
                        ],
                    },
                ]}
                onSend={(values) => post('/start', values)}
            />
        </>
    );
}
