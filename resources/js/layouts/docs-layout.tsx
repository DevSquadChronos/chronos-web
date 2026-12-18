import { Link } from '@inertiajs/react';
import { ArrowLeft, Menu } from 'lucide-react';
import type { PropsWithChildren, ReactNode } from 'react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import AppearanceToggleTab from '@/components/appearance-tabs';
import DocsCollectionSwitcher from '@/components/docs/docs-collection-switcher';
import DocsSearch from '@/components/docs/docs-search';
import DocsSidebarNav from '@/components/docs/docs-sidebar-nav';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { home } from '@/routes';
import type { DocsCollectionLink, DocsNavSection } from '@/types/docs';

type Props = PropsWithChildren<{
    collection: DocsCollectionLink;
    collections: DocsCollectionLink[];
    navigation: DocsNavSection[];
    currentSlug: string;
    aside?: ReactNode;
}>;

export default function DocsLayout({
    collection,
    collections,
    navigation,
    currentSlug,
    aside,
    children,
}: Readonly<Props>) {
    const { t } = useTranslation();
    const [menuOpen, setMenuOpen] = useState(false);

    return (
        <div className="min-h-svh bg-background text-foreground">
            <header className="sticky top-0 z-40 border-b border-border bg-background/90 backdrop-blur">
                <div className="mx-auto flex h-14 max-w-[90rem] items-center gap-3 px-4 lg:px-6">
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="lg:hidden"
                        aria-label={t('Open navigation')}
                        onClick={() => setMenuOpen(true)}
                    >
                        <Menu className="size-5" />
                    </Button>

                    <Link
                        href={collection.url}
                        className="flex items-baseline gap-2 no-underline"
                    >
                        <span className="text-lg font-extrabold tracking-tight">
                            Chronos
                        </span>
                        <span className="hidden text-sm text-muted-foreground sm:inline">
                            {collection.title}
                        </span>
                    </Link>

                    <DocsCollectionSwitcher
                        collections={collections}
                        currentKey={collection.key}
                        className="ml-2 hidden md:flex"
                    />

                    <DocsSearch
                        key={collection.key}
                        indexUrl={`${collection.url}/search-index.json`}
                        className="min-w-0 flex-1 sm:relative sm:ml-auto sm:w-80 sm:flex-none"
                    />

                    <div className="flex items-center gap-3">
                        <AppearanceToggleTab className="hidden sm:inline-flex" />
                        <Link
                            href={home()}
                            className="group inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm font-medium text-muted-foreground transition-colors hover:border-foreground/30 hover:text-foreground"
                        >
                            <ArrowLeft className="size-3.5 transition-transform group-hover:-translate-x-0.5" />
                            <span className="sr-only sm:not-sr-only">
                                {t('Back to Chronos')}
                            </span>
                        </Link>
                    </div>
                </div>
            </header>

            <Sheet open={menuOpen} onOpenChange={setMenuOpen}>
                <SheetContent side="left" className="w-72 overflow-y-auto p-4">
                    <SheetHeader className="p-0">
                        <SheetTitle>{collection.title}</SheetTitle>
                        <SheetDescription className="sr-only">
                            {t('Browse the documentation pages.')}
                        </SheetDescription>
                    </SheetHeader>
                    <DocsCollectionSwitcher
                        collections={collections}
                        currentKey={collection.key}
                        onNavigate={() => setMenuOpen(false)}
                        className="mt-3 flex-wrap"
                    />
                    <DocsSidebarNav
                        label={collection.title}
                        navigation={navigation}
                        currentSlug={currentSlug}
                        onNavigate={() => setMenuOpen(false)}
                    />
                </SheetContent>
            </Sheet>

            <div className="mx-auto grid max-w-[90rem] grid-cols-1 gap-x-10 px-4 lg:grid-cols-[16rem_minmax(0,1fr)] lg:px-6 xl:grid-cols-[16rem_minmax(0,1fr)_14rem]">
                <aside className="sticky top-14 hidden h-[calc(100svh-3.5rem)] overflow-y-auto py-8 pr-2 lg:block">
                    <DocsSidebarNav
                        label={collection.title}
                        navigation={navigation}
                        currentSlug={currentSlug}
                    />
                </aside>

                <main className="mx-auto w-full max-w-3xl min-w-0 py-8 lg:py-10">
                    {children}
                </main>

                <aside className="sticky top-14 hidden h-[calc(100svh-3.5rem)] overflow-y-auto py-10 xl:block">
                    {aside}
                </aside>
            </div>
        </div>
    );
}
