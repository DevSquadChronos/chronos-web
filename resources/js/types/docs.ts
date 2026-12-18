export type DocsPageLink = {
    slug: string;
    title: string;
    url: string;
};

export type DocsCollectionLink = {
    key: string;
    title: string;
    url: string;
};

export type DocsNavGroup = {
    group: string;
    pages: DocsPageLink[];
};

export type DocsNavEntry = DocsPageLink | DocsNavGroup;

export type DocsNavSection = {
    section: string;
    pages: DocsNavEntry[];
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
    markdownUrl: string;
};

export type DocsSearchEntry = {
    id: string;
    section: string;
    page: string;
    heading: string | null;
    subheading: string | null;
    text: string;
    url: string;
};
