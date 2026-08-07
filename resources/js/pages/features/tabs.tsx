import { Head, router, usePage } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import { tabs as tabsRoute } from '@/routes/index';

const TABS = [
    {
        key: 'one',
        label: 'One',
        content: 'Tab 1 content — renders first tab data.',
    },
    {
        key: 'two',
        label: 'Two',
        content: 'Tab 2 content — renders second tab data.',
    },
    {
        key: 'three',
        label: 'Three',
        content: 'Tab 3 content — renders third tab data.',
    },
] as const;

type TabKey = (typeof TABS)[number]['key'];

export default function TabsPage() {
    const { url } = usePage();
    const params = new URLSearchParams(url.split('?')[1] ?? '');
    const activeKey = (params.get('tab') as TabKey | null) ?? 'one';
    const activeTab = TABS.find((t) => t.key === activeKey) ?? TABS[0];

    function navigate(key: TabKey) {
        router.get(
            tabsRoute().url,
            { tab: key },
            { preserveState: true, replace: true },
        );
    }

    return (
        <>
            <Head title="Tabs" />
            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div>
                    <h1 className="text-2xl font-semibold">URL-Based Tabs</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Active tab is encoded in the URL — shareable and
                        browser-history-aware.
                    </p>
                </div>

                <div className="w-full border-b">
                    <nav className="-mb-px flex gap-4">
                        {TABS.map((t) => (
                            <button
                                key={t.key}
                                onClick={() => navigate(t.key)}
                                className={cn(
                                    'border-b-2 px-1 pb-3 text-sm font-medium transition-colors',
                                    activeTab.key === t.key
                                        ? 'border-primary text-primary'
                                        : 'text-muted-foreground hover:text-foreground border-transparent',
                                )}
                            >
                                {t.label}
                            </button>
                        ))}
                    </nav>
                </div>

                <div className="rounded-lg border p-6">
                    <p className="text-muted-foreground text-sm">
                        {activeTab.content}
                    </p>
                </div>
            </div>
        </>
    );
}
