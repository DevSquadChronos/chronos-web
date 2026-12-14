import { usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { Activity, ChevronRight, Cpu, Terminal, Usb } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import ItemUsersSheet from '@/components/dashboard/company/item-users-sheet';
import { SkeletonBlock } from '@/components/dashboard/section-card';
import DashboardWidget from '@/components/dashboard-widget';
import { Card } from '@/components/ui/card';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { SECTION_CARD_CLASSES } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { users as externalDeviceUsers } from '@/routes/dashboard/company/external-devices';
import { users as suspiciousActivityUsers } from '@/routes/dashboard/company/suspicious-activity';
import type {
    CompanyDashboardPageProps,
    CompanyRisk,
} from '@/types/company-dashboard';
import NotAvailableYet from './not-available-yet';
import SecurityItemsCard from './security-items-card';

type Props = {
    readonly organization: string;
    readonly query: Record<string, string>;
};

type RiskCardProps = {
    readonly icon: LucideIcon;
    readonly label: string;
    readonly children: React.ReactNode;
};

function RiskCardHeader({
    icon: Icon,
    label,
}: Readonly<{ icon: LucideIcon; label: string }>) {
    return (
        <div className="flex items-center gap-3">
            <span className="flex size-9 items-center justify-center rounded-full bg-muted text-muted-foreground">
                <Icon className="size-4" aria-hidden="true" />
            </span>
            <p className="text-sm font-semibold text-foreground">{label}</p>
        </div>
    );
}

function RiskCard({ icon, label, children }: RiskCardProps) {
    return (
        <Card className={`${SECTION_CARD_CLASSES} gap-4 p-5`}>
            <RiskCardHeader icon={icon} label={label} />
            {children}
        </Card>
    );
}

type RiskCountCardProps = {
    readonly icon: LucideIcon;
    readonly label: string;
    readonly tooltip: string;
    readonly subtitle: string;
    readonly value: (risk: CompanyRisk) => number;
    readonly format?: Intl.NumberFormatOptions;
    readonly caption?: string;
    readonly fetchUrl: string;
};

function RiskValue({
    value,
    format,
}: Readonly<Pick<RiskCountCardProps, 'value' | 'format'>>) {
    const { number } = useFormat();
    const { risk } = usePage<CompanyDashboardPageProps>().props;

    return risk === undefined ? null : (
        <p className="text-3xl/9 font-extrabold text-foreground tabular-nums">
            {number(value(risk), format)}
        </p>
    );
}

function RiskCountCard({
    icon,
    label,
    tooltip,
    subtitle,
    value,
    format,
    caption,
    fetchUrl,
}: RiskCountCardProps) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);

    return (
        <>
            <Tooltip>
                <TooltipTrigger asChild>
                    <button
                        type="button"
                        onClick={() => setOpen(true)}
                        className={`${SECTION_CARD_CLASSES} group relative gap-4 p-5 text-left transition hover:border-foreground/25 hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none`}
                    >
                        <ChevronRight
                            className="absolute top-4 right-4 size-4 text-muted-foreground transition group-hover:translate-x-0.5 group-hover:text-foreground"
                            aria-hidden="true"
                        />
                        <RiskCardHeader icon={icon} label={label} />
                        <DashboardWidget
                            slot="risk"
                            fallback={<SkeletonBlock className="h-8 w-12" />}
                        >
                            <RiskValue value={value} format={format} />
                        </DashboardWidget>
                        {caption && (
                            <p className="text-xs text-muted-foreground">
                                {caption}
                            </p>
                        )}
                    </button>
                </TooltipTrigger>
                <TooltipContent className="max-w-xs">{tooltip}</TooltipContent>
            </Tooltip>

            {open && (
                <ItemUsersSheet
                    fetchUrl={fetchUrl}
                    title={t('Needs attention')}
                    subtitle={subtitle}
                    onClose={() => setOpen(false)}
                />
            )}
        </>
    );
}

export default function RiskSection({ organization, query }: Props) {
    const { t } = useTranslation();

    return (
        <div className="flex flex-col gap-4">
            <div className="grid grid-cols-1 gap-4 @min-[640px]:grid-cols-2 @min-[1100px]:grid-cols-4">
                <RiskCountCard
                    icon={Usb}
                    label={t('External devices connected')}
                    tooltip={t(
                        'People who connected an external storage device in this period. Click to see who.',
                    )}
                    subtitle={t('connected an external device')}
                    value={(risk) => risk.externalDevices.count}
                    fetchUrl={externalDeviceUsers.url(
                        { organization },
                        { query },
                    )}
                />
                <RiskCountCard
                    icon={Terminal}
                    label={t('Suspicious commands')}
                    tooltip={t(
                        'Suspicious commands people ran in this period. Click to see who.',
                    )}
                    subtitle={t('used a suspicious command', {
                        context: 'people',
                    })}
                    value={(risk) => risk.suspiciousCommands.count}
                    fetchUrl={suspiciousActivityUsers.url(
                        { organization, pattern: 'suspicious_command' },
                        { query },
                    )}
                />
                <RiskCard icon={Cpu} label={t('Agent coverage')}>
                    <NotAvailableYet compact className="self-start" />
                </RiskCard>
                <RiskCountCard
                    icon={Activity}
                    label={t('Suspicious activity patterns')}
                    tooltip={t(
                        'Share of tracked time with artificial activity, such as a mouse jiggler or an auto-clicker, in this period. Click to see who.',
                    )}
                    subtitle={t('had artificial activity detected', {
                        context: 'people',
                    })}
                    value={(risk) =>
                        risk.suspiciousActivityPatterns.percent / 100
                    }
                    format={{ style: 'percent', maximumFractionDigits: 1 }}
                    caption={t('of tracked time · likely automated input')}
                    fetchUrl={suspiciousActivityUsers.url(
                        { organization, pattern: 'artificial_activity' },
                        { query },
                    )}
                />
            </div>

            <SecurityItemsCard />
        </div>
    );
}
