import { Head } from '@inertiajs/react';
import { ButtonAnchor } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';

export default function SignInProblem({ message }: { message: string }) {
    const { t } = useText();

    return (
        <>
            <Head title={t('sign_in.problem')} />
            <h1 className="text-2xl font-bold">{t('sign_in.problem')}</h1>
            <p className="mt-2 mb-6">{message}</p>
            <ButtonAnchor href={to('/login')}>{t('sign_in.again')}</ButtonAnchor>
        </>
    );
}
