export type DocsPageLink = {
    slug: string;
    title: string;
};

export type DocsNavSection = {
    section: string;
    pages: DocsPageLink[];
};

export type DocsHeading = {
    id: string;
    text: string;
    level: 2 | 3;
};

export type DocsPage = {
    slug: string;
    title: string;
    section: string;
    description: string | null;
    html: string;
};
