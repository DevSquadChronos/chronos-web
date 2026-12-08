import { Link } from '@inertiajs/react';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';

export type PageTab = {
    readonly key: string;
    readonly label: string;
    readonly href: string;
};

type Props = {
    readonly label: string;
    readonly tabs: readonly PageTab[];
    readonly current: string;
};

export default function PageTabs({ label, tabs, current }: Props) {
    if (tabs.length < 2) {
        return null;
    }

    return (
        <Tabs value={current} className="w-fit shrink-0">
            <TabsList aria-label={label} variant="segment">
                {tabs.map((tab) => (
                    <TabsTrigger key={tab.key} value={tab.key} asChild>
                        <Link href={tab.href}>{tab.label}</Link>
                    </TabsTrigger>
                ))}
            </TabsList>
        </Tabs>
    );
}
