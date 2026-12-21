import { BookOpen, Code, Laptop, Server } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import chronosMark from '@/images/chronos-mark.png';
import { index as docsIndex, show as docsPage } from '@/routes/docs/system';

type FinalSectionProps = {
    readonly repositoryUrl: string | null;
    readonly desktopDownloadUrl: string | null;
};

const MARK_MASK = `url(${chronosMark}) center / contain no-repeat`;

/**
 * The evening closing band. Not a timed section: its centre is where the scroll timeline ends,
 * so the workday provider finds it by its `final` id.
 */
export default function FinalSection({
    repositoryUrl,
    desktopDownloadUrl,
}: FinalSectionProps) {
    const { t } = useTranslation();

    return (
        <section
            id="final"
            aria-labelledby="final-h"
            className="lp-gridded lp-from-bottom lp-final overflow-hidden text-(--lp-hero-ink)"
        >
            <span
                aria-hidden="true"
                className="pointer-events-none absolute top-[-6vw] left-[-8vw] -z-10 block aspect-[1024/982] w-[clamp(260px,36vw,520px)] bg-(--lp-mark-ghost)"
                style={{ mask: MARK_MASK, WebkitMask: MARK_MASK }}
            />
            <div className="lp-wrap grid grid-cols-1 items-end gap-8 py-[clamp(72px,10vw,128px)] min-[861px]:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
                <div>
                    <h2 id="final-h">{t('Every hour, accounted for.')}</h2>
                    <p className="lp-lede mt-5">
                        {t(
                            "Install Chronos on your server, then put the timer in your team's menu bar.",
                        )}
                    </p>
                </div>
                <div className="flex flex-col gap-3">
                    <a
                        className="lp-btn lp-btn-primary justify-center"
                        href={docsPage.url('self-hosting-install')}
                    >
                        <Server aria-hidden="true" />
                        {t('Self-host Chronos')}
                    </a>
                    <div className="flex flex-wrap gap-3">
                        {desktopDownloadUrl && (
                            <a
                                className="lp-btn lp-btn-ghost flex-[1_1_200px] justify-center whitespace-nowrap"
                                href={desktopDownloadUrl}
                            >
                                <Laptop aria-hidden="true" />
                                {t('Download for macOS')}
                            </a>
                        )}
                        {repositoryUrl && (
                            <a
                                className="lp-btn lp-btn-ghost flex-[1_1_200px] justify-center whitespace-nowrap"
                                href={repositoryUrl}
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                <Code aria-hidden="true" />
                                {t('View on GitHub')}
                            </a>
                        )}
                        <a
                            className="lp-btn lp-btn-ghost flex-[1_1_200px] justify-center whitespace-nowrap"
                            href={docsIndex.url()}
                        >
                            <BookOpen aria-hidden="true" />
                            {t('Read the docs')}
                        </a>
                    </div>
                </div>
            </div>
        </section>
    );
}
