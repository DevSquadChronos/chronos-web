import { Head } from '@inertiajs/react';
import { useSyncExternalStore } from 'react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import chronosMark from '@/images/chronos-mark.png';
import { home } from '@/routes';

type Props = {
    readonly status: number;
};

const messages: Record<
    number,
    { titleKey: string; descriptionKey: string }
> = {
    403: {
        titleKey: 'errors.forbidden.title',
        descriptionKey: 'errors.forbidden.description',
    },
    404: {
        titleKey: 'errors.notFound.title',
        descriptionKey: 'errors.notFound.description',
    },
    419: {
        titleKey: 'errors.sessionExpired.title',
        descriptionKey: 'errors.sessionExpired.description',
    },
    429: {
        titleKey: 'errors.tooManyRequests.title',
        descriptionKey: 'errors.tooManyRequests.description',
    },
    500: {
        titleKey: 'errors.serverError.title',
        descriptionKey: 'errors.serverError.description',
    },
    503: {
        titleKey: 'errors.maintenance.title',
        descriptionKey: 'errors.maintenance.description',
    },
};

const subscribe = () => () => undefined;

export default function ErrorPage({ status }: Props) {
    const { t } = useTranslation();
    const { titleKey, descriptionKey } = messages[status] ?? messages[500];
    const title = t(titleKey);
    const description = t(descriptionKey);
    const markMask = `url(${chronosMark}) center / contain no-repeat`;
    const canGoBack = useSyncExternalStore(
        subscribe,
        () => globalThis.history.length > 1,
        () => false,
    );

    return (
        <>
            <Head title={title} />

            <main className="relative isolate grid min-h-screen place-items-center overflow-hidden bg-[linear-gradient(180deg,var(--color-background)_0%,#DCD0EE_100%)] px-6 py-16 font-sans text-sm leading-normal text-foreground antialiased dark:bg-[radial-gradient(70%_60%_at_100%_0%,rgba(95,32,135,.35),transparent_70%),linear-gradient(180deg,#120B2C,#0B0F22)]">
                <div className="flex w-full max-w-120 flex-col items-center gap-6 text-center">
                    <span
                        aria-hidden
                        className="block aspect-1024/982 w-20 bg-brand"
                        style={{ mask: markMask, WebkitMask: markMask }}
                    />

                    <span className="text-[96px] leading-none font-extrabold tracking-[-.04em] text-brand tabular-nums">
                        {status}
                    </span>

                    <div className="flex flex-col gap-2">
                        <h1 className="text-[28px] leading-[1.15] font-extrabold tracking-tight">
                            {title}
                        </h1>
                        <p className="text-body">{description}</p>
                    </div>

                    <div className="flex flex-wrap justify-center gap-3">
                        {canGoBack && (
                            <Button
                                variant="outline-neutral"
                                size="lg"
                                onClick={() => globalThis.history.back()}
                            >
                                {t('errors.goBack')}
                            </Button>
                        )}
                        <Button asChild size="lg">
                            <a href={home().url}>{t('errors.goHome')}</a>
                        </Button>
                    </div>
                </div>
            </main>
        </>
    );
}
