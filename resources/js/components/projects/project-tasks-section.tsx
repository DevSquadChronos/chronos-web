import { ChevronDown } from 'lucide-react';
import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';

type Props = {
    readonly title: string;
    readonly count: number;
    readonly actions?: ReactNode;
    readonly children: ReactNode;
};

export default function ProjectTasksSection({
    title,
    count,
    actions,
    children,
}: Props) {
    return (
        <Collapsible defaultOpen asChild>
            <section aria-label={title}>
                <div className="flex items-center gap-2">
                    <h3 className="min-w-0 flex-1">
                        <CollapsibleTrigger className="group/section flex w-full items-center gap-1.5 rounded-sm py-0.5 text-left text-xs font-bold tracking-wider text-muted-foreground uppercase hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none">
                            <ChevronDown
                                aria-hidden="true"
                                className="size-3.5 shrink-0 transition-transform group-data-[state=closed]/section:-rotate-90"
                            />
                            <span className="shrink-0">{title}</span>
                            <Badge variant="neutral" className="ml-auto">
                                {count}
                            </Badge>
                        </CollapsibleTrigger>
                    </h3>
                    {actions}
                </div>

                <CollapsibleContent className="pt-2">
                    {children}
                </CollapsibleContent>
            </section>
        </Collapsible>
    );
}
