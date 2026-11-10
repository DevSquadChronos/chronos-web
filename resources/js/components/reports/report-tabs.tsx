import type { ReactNode } from 'react';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import type { ReportTabOption } from '@/types/reports';

const TRIGGER_CLASSES =
    'h-9 flex-none rounded-none px-1 text-sm font-medium text-muted-foreground hover:text-foreground data-[state=active]:bg-transparent data-[state=active]:text-brand dark:data-[state=active]:bg-transparent dark:data-[state=active]:text-brand group-data-[orientation=horizontal]/tabs:after:bottom-0 after:bg-brand';

type Props = {
    readonly tabs: readonly ReportTabOption[];
    readonly value: string;
    readonly onChange: (tab: string) => void;
    readonly children: ReactNode;
};

export default function ReportTabs({ tabs, value, onChange, children }: Props) {
    return (
        <Tabs
            value={value}
            onValueChange={(next) => {
                if (next !== value) {
                    onChange(next);
                }
            }}
            className="gap-6"
        >
            <div className="border-b border-border">
                <TabsList
                    variant="line"
                    aria-label="Report tabs"
                    className="-mb-px h-9! gap-6 rounded-none p-0"
                >
                    {tabs.map((tab) => (
                        <TabsTrigger
                            key={tab.value}
                            value={tab.value}
                            className={TRIGGER_CLASSES}
                        >
                            {tab.label}
                        </TabsTrigger>
                    ))}
                </TabsList>
            </div>

            <TabsContent value={value}>{children}</TabsContent>
        </Tabs>
    );
}
