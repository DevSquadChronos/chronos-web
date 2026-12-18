export type LandingMeta = {
    title: string;
    description: string;
    url: string;
};

export type LandingPageProps = {
    repositoryUrl: string | null;
    desktopDownloadUrl: string | null;
    meta: LandingMeta;
};

export type WorkdayPhase = 'morning' | 'midday' | 'afternoon' | 'night';
