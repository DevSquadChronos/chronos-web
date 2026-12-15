import { Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import BrandLockup from '@/components/landing/brand-lockup';
import { useIsClient } from '@/hooks/use-is-client';
import { useFormat } from '@/lib/format';
import { llms, login, register } from '@/routes';
import { index as apiDocsIndex } from '@/routes/docs/api';
import { index as docsIndex, show as docsPage } from '@/routes/docs/system';

type LandingFooterProps = { readonly repositoryUrl: string | null };

type FooterLink = {
    readonly id: string;
    readonly labelKey: string;
    readonly href: string;
    /** Inertia page visit instead of a full page load. */
    readonly inertia?: boolean;
    readonly external?: boolean;
};

type FooterColumn = {
    readonly id: string;
    readonly titleKey: string;
    readonly links: readonly FooterLink[];
};

const LICENSE_NAME = 'Apache 2.0';

const PRODUCT_LINKS: readonly FooterLink[] = [
    { id: 'timer', labelKey: 'Timer', href: '#ch-1' },
    { id: 'integrations', labelKey: 'Integrations', href: '#ch-2' },
    { id: 'activity', labelKey: 'Activity', href: '#ch-5' },
    { id: 'reports', labelKey: 'Reports', href: '#ch-6' },
    { id: 'ai', labelKey: 'AI assistants (MCP)', href: '#ch-7' },
];

const RESOURCE_LINKS: readonly FooterLink[] = [
    { id: 'docs', labelKey: 'Documentation', href: docsIndex.url() },
    { id: 'api', labelKey: 'API reference', href: apiDocsIndex.url() },
    {
        id: 'self-hosting',
        labelKey: 'Self-hosting',
        href: docsPage.url('self-hosting-install'),
    },
    { id: 'llms', labelKey: 'llms.txt for AI tools', href: llms.url() },
];

const ACCOUNT_LINKS: readonly FooterLink[] = [
    { id: 'login', labelKey: 'Sign in', href: login.url(), inertia: true },
    {
        id: 'register',
        labelKey: 'Create account',
        href: register.url(),
        inertia: true,
    },
];

const LINK_CLASS =
    'rounded-sm text-sm text-[#A3A9BE] transition-colors hover:text-white focus-visible:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-electric';

function sourceLinks(repositoryUrl: string): readonly FooterLink[] {
    return [
        {
            id: 'github',
            labelKey: 'GitHub',
            href: repositoryUrl,
            external: true,
        },
        {
            id: 'license',
            labelKey: 'License',
            href: `${repositoryUrl.replace(/\/+$/, '')}/blob/HEAD/LICENSE`,
            external: true,
        },
    ];
}

function FooterAnchor({
    link,
    label,
}: {
    readonly link: FooterLink;
    readonly label: string;
}) {
    if (link.inertia) {
        return (
            <Link href={link.href} className={LINK_CLASS}>
                {label}
            </Link>
        );
    }

    return (
        <a
            href={link.href}
            className={LINK_CLASS}
            {...(link.external
                ? { target: '_blank', rel: 'noopener noreferrer' }
                : {})}
        >
            {label}
        </a>
    );
}

/** Opaque oxford footer: brand, links that resolve, and the copyright line. */
export default function LandingFooter({ repositoryUrl }: LandingFooterProps) {
    const { t } = useTranslation();
    const format = useFormat();
    const isClient = useIsClient();
    const year = isClient ? format.date(new Date(), { year: 'numeric' }) : '';

    const columns: readonly FooterColumn[] = [
        { id: 'product', titleKey: 'Product', links: PRODUCT_LINKS },
        { id: 'resources', titleKey: 'Resources', links: RESOURCE_LINKS },
        { id: 'account', titleKey: 'Account', links: ACCOUNT_LINKS },
    ];

    return (
        <footer className="relative z-10 bg-oxford text-[#E7E3F0] shadow-[0_-1px_0_rgba(212,196,234,.12)]">
            <div className="mx-auto grid max-w-[1280px] grid-cols-2 gap-8 px-4 pt-16 pb-10 sm:px-8 lg:grid-cols-[minmax(0,1.4fr)_repeat(4,minmax(0,1fr))]">
                <div className="col-span-2 lg:col-span-1">
                    <BrandLockup size="sm" />
                    <p className="mt-4 max-w-[22em] text-sm leading-relaxed text-[#A3A9BE]">
                        {t(
                            'Open-source time tracking for teams, on the web and on macOS.',
                        )}
                    </p>
                </div>
                {columns.map((column) => (
                    <nav
                        key={column.id}
                        aria-labelledby={`footer-${column.id}`}
                    >
                        <h2
                            id={`footer-${column.id}`}
                            className="text-sm font-semibold text-white"
                        >
                            {t(column.titleKey)}
                        </h2>
                        <ul className="mt-3 flex flex-col gap-2">
                            {column.links.map((link) => (
                                <li key={link.id}>
                                    <FooterAnchor
                                        link={link}
                                        label={t(link.labelKey)}
                                    />
                                </li>
                            ))}
                        </ul>
                    </nav>
                ))}
                <nav aria-labelledby="footer-source">
                    <h2
                        id="footer-source"
                        className="text-sm font-semibold text-white"
                    >
                        {t('Source')}
                    </h2>
                    <ul className="mt-3 flex flex-col gap-2">
                        {repositoryUrl ? (
                            sourceLinks(repositoryUrl).map((link) => (
                                <li key={link.id}>
                                    <FooterAnchor
                                        link={link}
                                        label={
                                            link.id === 'license'
                                                ? `${t(link.labelKey)} (${LICENSE_NAME})`
                                                : t(link.labelKey)
                                        }
                                    />
                                </li>
                            ))
                        ) : (
                            <li className="text-sm text-[#A3A9BE]">
                                {LICENSE_NAME}
                            </li>
                        )}
                    </ul>
                </nav>
                <div className="col-span-2 mt-8 border-t border-[rgba(212,196,234,.12)] pt-5 text-xs text-[#8E93A8] lg:col-span-5">
                    <p>
                        {t('© {{year}} Chronos. Built by DevSquad.', { year })}
                    </p>
                </div>
            </div>
        </footer>
    );
}
