import { useCallback, useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { REPORT_TAB_LABEL_KEYS } from '@/lib/reports';
import { cn } from '@/lib/utils';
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
    const { t } = useTranslation();
    const listRef = useRef<HTMLDivElement>(null);
    const [hasMoreToScroll, setHasMoreToScroll] = useState(false);

    const updateScrollHint = useCallback(() => {
        const list = listRef.current;

        if (list === null) {
            return;
        }

        setHasMoreToScroll(
            list.scrollLeft + list.clientWidth < list.scrollWidth - 1,
        );
    }, []);

    useEffect(() => {
        updateScrollHint();
        window.addEventListener('resize', updateScrollHint);

        return () => window.removeEventListener('resize', updateScrollHint);
    }, [tabs, updateScrollHint]);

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
                    ref={listRef}
                    onScroll={updateScrollHint}
                    variant="line"
                    aria-label={t('reports.tabs.ariaLabel')}
                    className={cn(
                        '-mb-px h-9! w-full [scrollbar-width:none] gap-6 rounded-none p-0 [&::-webkit-scrollbar]:hidden',
                        hasMoreToScroll &&
                            '[mask-image:linear-gradient(to_right,black_calc(100%-2.5rem),transparent)]',
                    )}
                >
                    {tabs.map((tab) => {
                        const labelKey = REPORT_TAB_LABEL_KEYS[tab.value];

                        return (
                            <TabsTrigger
                                key={tab.value}
                                value={tab.value}
                                className={TRIGGER_CLASSES}
                            >
                                {labelKey === undefined
                                    ? tab.label
                                    : t(labelKey)}
                            </TabsTrigger>
                        );
                    })}
                </TabsList>
            </div>

            <TabsContent value={value}>{children}</TabsContent>
        </Tabs>
    );
}
