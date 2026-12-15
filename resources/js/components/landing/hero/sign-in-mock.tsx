import { useTranslation } from 'react-i18next';
import MockFrame from '@/components/landing/mock-frame';
import { cn } from '@/lib/utils';

const SAMPLE_EMAIL = 'marcos@acme.studio';
const PASSWORD_DOTS = '••••••••••';

const FIELD_CLASSES =
    'flex h-10 items-center rounded-xl border border-input bg-card px-3.5 text-sm text-foreground';

/** The sign-in card, scaled down, for the hero. */
export default function SignInMock({
    className,
}: {
    readonly className?: string;
}) {
    const { t } = useTranslation();

    return (
        <MockFrame
            designWidth={432}
            designHeight={520}
            chrome="none"
            description={t('The Chronos sign-in screen')}
            className={cn('rounded-xl', className)}
        >
            <div className="flex size-full flex-col bg-card px-9 pt-9 pb-8 font-sans text-sm text-foreground">
                <span className="text-[11px] font-bold tracking-[.14em] text-brand uppercase">
                    {t('Sign in')}
                </span>
                <p className="mt-1.5 mb-1 text-[30px] leading-[1.15] font-extrabold tracking-[-.025em]">
                    {t('Welcome back')}
                </p>
                <p className="text-body">
                    {t('Sign in to your Chronos workspace.')}
                </p>

                <span className="mt-7 font-semibold">{t('Email')}</span>
                <span className={cn(FIELD_CLASSES, 'mt-2')}>
                    {SAMPLE_EMAIL}
                </span>

                <span className="mt-[22px] flex items-baseline justify-between">
                    <span className="font-semibold">{t('Password')}</span>
                    <span className="text-[13px] font-semibold text-brand">
                        {t('Forgot password?')}
                    </span>
                </span>
                <span className={cn(FIELD_CLASSES, 'mt-2 tracking-[.2em]')}>
                    {PASSWORD_DOTS}
                </span>

                <span className="btn-primary mt-7 flex h-11 items-center justify-center text-sm">
                    {t('Sign in')}
                </span>

                <span className="my-[22px] flex items-center gap-3 text-xs text-muted-foreground">
                    <span className="h-px flex-1 bg-border" />
                    {t('or')}
                    <span className="h-px flex-1 bg-border" />
                </span>

                <span className="flex h-11 items-center justify-center rounded-full border border-input text-sm font-semibold">
                    {t('Continue with Google')}
                </span>
            </div>
        </MockFrame>
    );
}
