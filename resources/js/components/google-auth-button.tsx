import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import GoogleIcon from '@/icons/google';
import { redirect } from '@/routes/auth/google';

type Props = {
    readonly intent: 'login' | 'register';
};

export default function GoogleAuthButton({ intent }: Props) {
    const { t } = useTranslation();

    return (
        <Button variant="outline-neutral" size="lg" display="block" asChild>
            <a href={redirect.url({ query: { intent } })}>
                <GoogleIcon className="size-[18px]" />
                {t('Continue with Google')}
            </a>
        </Button>
    );
}
