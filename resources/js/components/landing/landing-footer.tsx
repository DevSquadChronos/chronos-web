import { useTranslation } from 'react-i18next';
import { useIsClient } from '@/hooks/use-is-client';
import { useFormat } from '@/lib/format';
import { index as docsIndex, show as docsPage } from '@/routes/docs/system';

type LandingFooterProps = { readonly repositoryUrl: string | null };

const LINK_CLASS =
    'rounded-sm no-underline transition-colors hover:text-(--lp-ink)';

/** Footer: who makes Chronos, its license, and the links that lead off the page. */
export default function LandingFooter({ repositoryUrl }: LandingFooterProps) {
    const { t } = useTranslation();
    const format = useFormat();
    const isClient = useIsClient();

    return (
        <footer className="bg-(--lp-footer-bg) text-sm text-(--lp-ink-2)">
            <div className="lp-wrap flex flex-wrap justify-between gap-x-6 gap-y-3 pt-[26px] pb-[72px]">
                <div className="flex flex-col gap-1">
                    <p>
                        {t(
                            'Source-available under the Apache License 2.0 with the Commons Clause.',
                        )}
                    </p>
                    {isClient && (
                        <p>
                            {t('© {{year}} Chronos. Built by DevSquad.', {
                                year: format.date(new Date(), {
                                    year: 'numeric',
                                }),
                            })}
                        </p>
                    )}
                </div>
                <nav
                    aria-label={t('Footer')}
                    className="flex flex-wrap content-start gap-x-5 gap-y-2"
                >
                    <a className={LINK_CLASS} href={docsIndex.url()}>
                        {t('Read the docs')}
                    </a>
                    {repositoryUrl && (
                        <a
                            className={LINK_CLASS}
                            href={repositoryUrl}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            {t('View on GitHub')}
                        </a>
                    )}
                    <a
                        className={LINK_CLASS}
                        href={docsPage.url('self-hosting-install')}
                    >
                        {t('Self-host Chronos')}
                    </a>
                </nav>
            </div>
        </footer>
    );
}
