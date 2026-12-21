import { Code } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import LandingSection, {
    SectionStamp,
} from '@/components/landing/sections/landing-section';
import { index as docsIndex, show as docsPage } from '@/routes/docs/system';

type SourceSectionProps = { readonly repositoryUrl: string | null };

const LICENSE_NAME = 'Apache 2.0';

/** Each language named in its own language, so it is never translated. */
const LANGUAGE_NAMES: ReadonlyArray<{
    readonly id: string;
    readonly name: string;
}> = [
    { id: 'en', name: 'English' },
    { id: 'pt', name: 'Português' },
    { id: 'es', name: 'Español' },
];

const SELF_HOSTING_STEPS: ReadonlyArray<{
    readonly id: string;
    readonly titleKey: string;
    readonly descriptionKey: string;
    readonly docs: ReadonlyArray<{
        readonly slug: string;
        readonly labelKey: string;
    }>;
}> = [
    {
        id: 'install',
        titleKey: 'Install',
        descriptionKey:
            'Get Chronos and its services running on your infrastructure.',
        docs: [
            { slug: 'self-hosting-install', labelKey: 'Installation guide' },
        ],
    },
    {
        id: 'configure',
        titleKey: 'Configure',
        descriptionKey:
            'Set up your organization, sign-in and integrations, then point the desktop app at your server.',
        docs: [
            {
                slug: 'self-hosting-configuration',
                labelKey: 'Configuration guide',
            },
            {
                slug: 'self-hosting-desktop-app',
                labelKey: 'Desktop app setup',
            },
        ],
    },
    {
        id: 'operate',
        titleKey: 'Operate',
        descriptionKey: 'Run Chronos day to day on your own infrastructure.',
        docs: [
            { slug: 'self-hosting-operations', labelKey: 'Operations guide' },
        ],
    },
];

/** 18:00, your server: the license, the languages and the self-hosting steps from the docs. */
export default function SourceSection({ repositoryUrl }: SourceSectionProps) {
    const { t } = useTranslation();

    return (
        <LandingSection id="source" headingId="source-h">
            <div className="lp-wrap grid grid-cols-1 items-start gap-[clamp(28px,5vw,72px)] min-[961px]:grid-cols-2">
                <div>
                    <SectionStamp id="source" />
                    <h2 id="source-h">
                        {t('Your server, your hours, code you can read.')}
                    </h2>
                    <p className="mt-7 mb-[18px] flex flex-col gap-0.5">
                        <b className="font-mono text-[clamp(40px,5.6vw,76px)] leading-none font-medium tracking-[-0.05em] text-(--lp-brand-ink)">
                            {LICENSE_NAME}
                        </b>
                        <span className="text-[clamp(20px,2.2vw,28px)] font-extrabold tracking-[-0.02em]">
                            {t('with Commons Clause')}
                        </span>
                    </p>
                    <p className="lp-lede">
                        {t(
                            "Chronos is source-available. You can read the code, run it and change it. The Commons Clause means you can't sell Chronos itself, or a service built on it.",
                        )}
                    </p>
                    <ul
                        aria-label={t('Available languages')}
                        className="mt-[26px] flex flex-wrap gap-x-5 gap-y-2 text-[clamp(22px,2.6vw,30px)] font-extrabold tracking-[-0.03em] text-(--lp-ink-3)"
                    >
                        {LANGUAGE_NAMES.map((language) => (
                            <li
                                key={language.id}
                                lang={language.id}
                                className="first:text-(--lp-ink)"
                            >
                                {language.name}
                            </li>
                        ))}
                    </ul>
                    <div className="mt-[30px] flex flex-wrap gap-3">
                        {repositoryUrl && (
                            <a
                                className="lp-btn lp-btn-primary"
                                href={repositoryUrl}
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                <Code aria-hidden="true" />
                                {t('View on GitHub')}
                            </a>
                        )}
                        <a
                            className={
                                repositoryUrl
                                    ? 'lp-btn lp-btn-line'
                                    : 'lp-btn lp-btn-primary'
                            }
                            href={docsIndex.url()}
                        >
                            {t('Read the docs')}
                        </a>
                    </div>
                </div>
                <div>
                    <h3 className="mb-3.5">
                        {t('Self-hosting, as the docs walk it')}
                    </h3>
                    <ol className="lp-steps">
                        {SELF_HOSTING_STEPS.map((step) => (
                            <li key={step.id}>
                                <div>
                                    <b className="mb-0.5 block text-[19px] tracking-[-0.02em]">
                                        {t(step.titleKey)}
                                    </b>
                                    <p className="text-[15.5px] text-(--lp-ink-2)">
                                        {t(step.descriptionKey)}
                                    </p>
                                    <p className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-[15px] font-semibold">
                                        {step.docs.map((doc) => (
                                            <a
                                                key={doc.slug}
                                                href={docsPage.url(doc.slug)}
                                                className="text-(--lp-brand-ink) underline decoration-(--lp-line-strong) underline-offset-4 transition-colors hover:decoration-(--lp-brand-ink)"
                                            >
                                                {t(doc.labelKey)}
                                            </a>
                                        ))}
                                    </p>
                                </div>
                            </li>
                        ))}
                    </ol>
                </div>
            </div>
        </LandingSection>
    );
}
