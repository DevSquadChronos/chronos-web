export type PaginatorLink = {
    url: string | null;
    label: string;
    active: boolean;
};

export type Paginator<T = unknown> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: PaginatorLink[];
};
