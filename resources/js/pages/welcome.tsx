import '../../css/landing.css';
import ChapterActivity from '@/components/landing/chapters/chapter-activity';
import ChapterAiApi from '@/components/landing/chapters/chapter-ai-api';
import ChapterIdleMeetings from '@/components/landing/chapters/chapter-idle-meetings';
import ChapterJiraCalendar from '@/components/landing/chapters/chapter-jira-calendar';
import ChapterReports from '@/components/landing/chapters/chapter-reports';
import ChapterTeam from '@/components/landing/chapters/chapter-team';
import ChapterTimer from '@/components/landing/chapters/chapter-timer';
import CloseSection from '@/components/landing/close-section';
import HeroSection from '@/components/landing/hero/hero-section';
import LandingFooter from '@/components/landing/landing-footer';
import LandingHead from '@/components/landing/landing-head';
import LandingNav from '@/components/landing/landing-nav';
import TrustBand from '@/components/landing/trust-band';
import PhaseBackgrounds from '@/components/landing/workday/phase-backgrounds';
import WorkdayRail from '@/components/landing/workday/rail';
import { WorkdayProvider } from '@/components/landing/workday/workday-context';
import WorkdayIntro from '@/components/landing/workday/workday-intro';
import type { LandingPageProps } from '@/types/landing';

export default function Welcome({
    repositoryUrl,
    desktopDownloadUrl,
    meta,
}: Readonly<LandingPageProps>) {
    return (
        <>
            <LandingHead meta={meta} />
            <WorkdayProvider>
                <div className="relative isolate min-h-svh overflow-x-clip bg-background font-sans text-foreground antialiased">
                    <PhaseBackgrounds />
                    <LandingNav repositoryUrl={repositoryUrl} />
                    <main className="relative z-10">
                        <HeroSection desktopDownloadUrl={desktopDownloadUrl} />
                        <section
                            id="day"
                            aria-labelledby="day-title"
                            className="relative py-20 lg:py-32"
                        >
                            <WorkdayIntro />
                            <div className="mx-auto mt-12 grid max-w-[1280px] gap-10 px-4 sm:px-8 lg:mt-16 lg:grid-cols-[280px_minmax(0,1fr)] lg:gap-12">
                                <WorkdayRail />
                                <div className="min-w-0">
                                    <ChapterTimer />
                                    <ChapterJiraCalendar />
                                    <ChapterIdleMeetings />
                                    <ChapterTeam />
                                    <ChapterActivity />
                                    <ChapterReports />
                                    <ChapterAiApi />
                                </div>
                            </div>
                        </section>
                        <TrustBand />
                        <CloseSection repositoryUrl={repositoryUrl} />
                    </main>
                    <LandingFooter repositoryUrl={repositoryUrl} />
                </div>
            </WorkdayProvider>
        </>
    );
}
