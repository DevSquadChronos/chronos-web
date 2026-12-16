import '../../css/landing.css';
import LandingHero from '@/components/landing/hero/landing-hero';
import LandingFooter from '@/components/landing/landing-footer';
import LandingHead from '@/components/landing/landing-head';
import FinalSection from '@/components/landing/sections/final-section';
import HourSection from '@/components/landing/sections/hour-section';
import IntegrationsSection from '@/components/landing/sections/integrations-section';
import SeatsSection from '@/components/landing/sections/seats-section';
import SourceSection from '@/components/landing/sections/source-section';
import TeamSection from '@/components/landing/sections/team-section';
import TrustSection from '@/components/landing/sections/trust-section';
import { TrayTimerProvider } from '@/components/landing/tray/tray-timer-context';
import WorkdayDock from '@/components/landing/workday/dock';
import { WorkdayProvider } from '@/components/landing/workday/workday-context';
import type { LandingPageProps } from '@/types/landing';

export default function Welcome({
    repositoryUrl,
    desktopDownloadUrl,
    meta,
}: Readonly<LandingPageProps>) {
    return (
        <>
            <LandingHead meta={meta} />
            <WorkdayProvider endId="final">
                <TrayTimerProvider>
                    <div className="lp relative min-h-svh overflow-x-clip font-sans antialiased">
                        <LandingHero
                            repositoryUrl={repositoryUrl}
                            desktopDownloadUrl={desktopDownloadUrl}
                        />
                        <main id="main">
                            <HourSection />
                            <SeatsSection />
                            <TeamSection />
                            <IntegrationsSection />
                            <TrustSection />
                            <SourceSection repositoryUrl={repositoryUrl} />
                            <FinalSection
                                repositoryUrl={repositoryUrl}
                                desktopDownloadUrl={desktopDownloadUrl}
                            />
                        </main>
                        <LandingFooter repositoryUrl={repositoryUrl} />
                        <WorkdayDock />
                    </div>
                </TrayTimerProvider>
            </WorkdayProvider>
        </>
    );
}
