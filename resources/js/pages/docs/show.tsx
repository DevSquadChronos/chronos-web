import { Head } from '@inertiajs/react';
import DocsArticle from '@/components/docs/docs-article';
import DocsPager from '@/components/docs/docs-pager';
import DocsTableOfContents from '@/components/docs/docs-table-of-contents';
import DocsLayout from '@/layouts/docs-layout';
import type {
    DocsCollectionLink,
    DocsHeading,
    DocsNavSection,
    DocsPage,
    DocsPageLink,
} from '@/types/docs';

type Props = {
    readonly collection: DocsCollectionLink;
    readonly collections: DocsCollectionLink[];
    readonly page: DocsPage;
    readonly headings: DocsHeading[];
    readonly navigation: DocsNavSection[];
    readonly previous: DocsPageLink | null;
    readonly next: DocsPageLink | null;
};

export default function DocsShow({
    collection,
    collections,
    page,
    headings,
    navigation,
    previous,
    next,
}: Props) {
    return (
        <DocsLayout
            collection={collection}
            collections={collections}
            navigation={navigation}
            currentSlug={page.slug}
            aside={<DocsTableOfContents headings={headings} />}
        >
            <Head title={`${page.title} · ${collection.title}`}>
                {page.description && (
                    <meta name="description" content={page.description} />
                )}
                <link
                    rel="alternate"
                    type="text/markdown"
                    href={page.markdownUrl}
                />
            </Head>

            <p className="mb-2 text-sm font-medium text-brand">
                {page.section}
            </p>
            <h1 className="text-3xl font-bold tracking-tight">{page.title}</h1>
            {page.description && (
                <p className="mt-3 text-lg text-muted-foreground">
                    {page.description}
                </p>
            )}

            <div className="mt-8">
                <DocsArticle html={page.html} />
            </div>

            <DocsPager previous={previous} next={next} />
        </DocsLayout>
    );
}
