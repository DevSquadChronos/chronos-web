import { usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { Activity, Cpu, Terminal, Usb } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { SkeletonBlock } from '@/components/dashboard/section-card';
import DashboardWidget from '@/components/dashboard-widget';
import { Card } from '@/components/ui/card';
import { SECTION_CARD_CLASSES } from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import type { CompanyDashboardPageProps } from '@/types/company-dashboard';
import NotAvailableYet from './not-available-yet';
import PlaceholderCard from './placeholder-card';

type RiskCardProps = {
    readonly icon: LucideIcon;
    readonly label: string;
    readonly children: React.ReactNode;
};

function RiskCard({ icon: Icon, label, children }: RiskCardProps) {
    return (
        <Card className={`${SECTION_CARD_CLASSES} gap-4 p-5`}>
            <div className="flex items-center gap-3">
                <span className="flex size-9 items-center justify-center rounded-full bg-muted text-muted-foreground">
                    <Icon className="size-4" aria-hidden="true" />
                </span>
                <p className="text-sm font-semibold text-foreground">{label}</p>
            </div>
            {children}
        </Card>
    );
}

function ExternalDevicesCount() {
    const { number } = useFormat();
    const { risk } = usePage<CompanyDashboardPageProps>().props;

    return risk === undefined ? null : (
        <p className="text-3xl/9 font-extrabold text-foreground tabular-nums">
            {number(risk.externalDevices.count)}
        </p>
    );
}

export default function RiskSection() {
    const { t } = useTranslation();

    return (
        <div className="flex flex-col gap-4">
            <div className="grid grid-cols-1 gap-4 @min-[640px]:grid-cols-2 @min-[1100px]:grid-cols-4">
                <RiskCard
                    icon={Usb}
                    label={t('dashboard.risk.externalDevices')}
                >
                    <DashboardWidget
                        slot="risk"
                        fallback={<SkeletonBlock className="h-8 w-12" />}
                    >
                        <ExternalDevicesCount />
                    </DashboardWidget>
                </RiskCard>
                <RiskCard
                    icon={Terminal}
                    label={t('dashboard.risk.suspiciousCommands')}
                >
                    <NotAvailableYet compact className="self-start" />
                </RiskCard>
                <RiskCard icon={Cpu} label={t('dashboard.risk.agentCoverage')}>
                    <NotAvailableYet compact className="self-start" />
                </RiskCard>
                <RiskCard
                    icon={Activity}
                    label={t('dashboard.risk.suspiciousPatterns')}
                >
                    <NotAvailableYet compact className="self-start" />
                </RiskCard>
            </div>

            <PlaceholderCard
                title={t('dashboard.risk.needsAttention')}
                subtitle={t('dashboard.risk.openSecurity')}
            />
        </div>
    );
}
