import type { LucideIcon } from 'lucide-react';
import {
    Clock4,
    FileCode2,
    KeyRound,
    ShieldAlert,
    UserCog,
} from 'lucide-react';
import { useTranslation } from 'react-i18next';

type TrustItem = {
    readonly id: string;
    readonly icon: LucideIcon;
    readonly titleKey: string;
    readonly descriptionKey: string;
};

const TRUST_ITEMS: readonly TrustItem[] = [
    {
        id: 'open-source',
        icon: FileCode2,
        titleKey: 'Open source',
        descriptionKey:
            'Licensed under Apache 2.0. Read the code and run it on your own servers.',
    },
    {
        id: 'two-factor',
        icon: KeyRound,
        titleKey: 'Two-factor authentication',
        descriptionKey:
            'Organizations can require two-factor authentication for every member.',
    },
    {
        id: 'roles',
        icon: UserCog,
        titleKey: 'Custom roles',
        descriptionKey:
            'Create your own roles and choose exactly what each one can see and do.',
    },
    {
        id: 'signed-data',
        icon: Clock4,
        titleKey: 'Signed data, trusted clock',
        descriptionKey:
            'Desktop data is signed so tampering shows, and tracked time follows a trusted server clock.',
    },
    {
        id: 'suspicious-activity',
        icon: ShieldAlert,
        titleKey: 'Suspicious activity detection',
        descriptionKey:
            'Flags artificial activity such as mouse jigglers, suspicious commands, USB drives and changed git remotes.',
    },
];

/** Opaque band between the workday and the close listing the security and openness facts. */
export default function TrustBand() {
    const { t } = useTranslation();

    return (
        <section
            aria-labelledby="trust-title"
            className="relative bg-background py-20 text-foreground lg:py-32"
        >
            <div className="mx-auto max-w-[1280px] px-4 sm:px-8">
                <div className="max-w-2xl">
                    <p className="text-xs font-bold tracking-[.14em] text-primary uppercase dark:text-electric">
                        {t('Security and openness')}
                    </p>
                    <h2
                        id="trust-title"
                        className="mt-3 text-[34px] leading-[1.08] font-extrabold tracking-[-.035em] text-balance sm:text-[46px]"
                    >
                        {t('Built to be trusted.')}
                    </h2>
                </div>
                <ul className="mt-12 grid gap-4 sm:grid-cols-2 lg:mt-16 lg:grid-cols-5">
                    {TRUST_ITEMS.map(
                        ({ id, icon: Icon, titleKey, descriptionKey }) => (
                            <li
                                key={id}
                                className="flex flex-col rounded-2xl bg-card p-6 text-card-foreground shadow-[0_32px_64px_-32px_rgba(20,11,46,.55),0_0_0_1px_rgba(95,32,135,.08)] dark:bg-[rgba(17,26,46,.88)] dark:shadow-[0_32px_64px_-24px_rgba(0,0,0,.6),0_0_0_1px_rgba(212,196,234,.12)]"
                            >
                                <span className="flex size-10 items-center justify-center rounded-full bg-primary/10 text-primary dark:bg-electric/10 dark:text-electric">
                                    <Icon
                                        aria-hidden="true"
                                        className="size-5"
                                    />
                                </span>
                                <h3 className="mt-5 text-base leading-snug font-bold">
                                    {t(titleKey)}
                                </h3>
                                <p className="mt-2 text-sm leading-relaxed text-muted-foreground">
                                    {t(descriptionKey)}
                                </p>
                            </li>
                        ),
                    )}
                </ul>
            </div>
        </section>
    );
}
