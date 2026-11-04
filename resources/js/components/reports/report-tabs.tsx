import type { ReactNode } from 'react';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import type { ReportTabOption } from '@/types/reports';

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
            className="gap-5"
        >
            <TabsList
                variant="line"
                aria-label="Report tabs"
                className="pb-1.5"
            >
                {tabs.map((tab) => (
                    <TabsTrigger key={tab.value} value={tab.value}>
                        {tab.label}
                    </TabsTrigger>
                ))}
            </TabsList>

            <TabsContent value={value}>{children}</TabsContent>
        </Tabs>
    );
}
