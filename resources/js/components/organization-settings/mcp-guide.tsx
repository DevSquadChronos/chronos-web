import { Check, ChevronDown, Eye } from 'lucide-react';
import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    mcpHowItWorks,
    mcpLimits,
    mcpToolAreas,
    mcpTroubleshooting,
} from '@/lib/mcp';

const toolCount = mcpToolAreas.reduce(
    (count, area) => count + area.tools.length,
    0,
);

function Section({
    title,
    lead,
    children,
}: {
    readonly title: string;
    readonly lead: string;
    readonly children: ReactNode;
}) {
    return (
        <section className="flex flex-col gap-3">
            <div className="flex flex-col gap-0.5">
                <h3 className="text-lg font-extrabold tracking-tight">
                    {title}
                </h3>
                <p className="text-sm text-pretty text-muted-foreground">
                    {lead}
                </p>
            </div>
            {children}
        </section>
    );
}

export function McpHowItWorks({
    connected,
    organizationName,
}: {
    readonly connected: boolean;
    readonly organizationName: string;
}) {
    return (
        <Section
            title="How it works"
            lead="Your assistant talks to one Chronos endpoint. You sign in once, and every call runs as you, with the same permissions you have in the web app."
        >
            <ol className="grid gap-4 @min-[768px]:grid-cols-5">
                {mcpHowItWorks.map((step, position) => (
                    <li key={step.label} className="flex flex-col gap-2">
                        <div className="flex items-center gap-3">
                            <span
                                className={
                                    connected
                                        ? 'flex size-8 shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground'
                                        : 'flex size-8 shrink-0 items-center justify-center rounded-full border text-xs font-semibold text-muted-foreground'
                                }
                            >
                                {connected ? (
                                    <Check className="size-4" aria-hidden />
                                ) : (
                                    position + 1
                                )}
                            </span>
                            {position < mcpHowItWorks.length - 1 && (
                                <span
                                    aria-hidden
                                    className={
                                        connected
                                            ? 'hidden h-0.5 flex-1 rounded-full bg-primary @min-[768px]:block'
                                            : 'hidden h-0.5 flex-1 rounded-full bg-border @min-[768px]:block'
                                    }
                                />
                            )}
                        </div>
                        <p className="text-sm font-semibold">
                            {step.label}
                            {connected && (
                                <span className="sr-only"> (done)</span>
                            )}
                        </p>
                        <p className="text-xs text-pretty text-muted-foreground">
                            {step.description.replace(
                                '{organization}',
                                organizationName,
                            )}
                        </p>
                    </li>
                ))}
            </ol>
        </Section>
    );
}

export function McpReference() {
    return (
        <>
            <Section
                title="Your tools"
                lead={`${toolCount} tools, by area. They only read, and return only what you already see in Chronos.`}
            >
                {mcpToolAreas.map((area) => (
                    <div key={area.name} className="flex flex-col gap-3">
                        <div className="flex items-center gap-2">
                            <h4 className="text-sm font-semibold">
                                {area.name}
                            </h4>
                            <Badge variant="neutral">{area.tools.length}</Badge>
                        </div>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Tool</TableHead>
                                    <TableHead>What it does</TableHead>
                                    <TableHead>Type</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {area.tools.map((tool) => (
                                    <TableRow key={tool.name}>
                                        <TableCell className="font-mono text-xs">
                                            {tool.name}
                                        </TableCell>
                                        <TableCell className="min-w-64 whitespace-normal text-muted-foreground">
                                            {tool.description}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="neutral">
                                                <Eye aria-hidden />
                                                Read
                                            </Badge>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                ))}
            </Section>

            <Section
                title="Limits and safety"
                lead="What your assistant can and can’t do with your connection."
            >
                <div className="grid gap-4 @min-[640px]:grid-cols-2 @min-[1024px]:grid-cols-3">
                    {mcpLimits.map((limit) => (
                        <Card key={limit.title}>
                            <CardContent className="flex items-start gap-4">
                                <span className="flex size-8 shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground">
                                    <limit.icon
                                        className="size-4"
                                        aria-hidden
                                    />
                                </span>
                                <div className="flex flex-col gap-1">
                                    <p className="text-sm font-semibold">
                                        {limit.title}
                                    </p>
                                    <p className="text-sm text-pretty text-muted-foreground">
                                        {limit.body}
                                    </p>
                                </div>
                            </CardContent>
                        </Card>
                    ))}
                </div>
            </Section>

            <Section
                title="Troubleshooting"
                lead="The usual fixes, in the order people need them."
            >
                <Card>
                    <CardContent className="flex flex-col divide-y py-0">
                        {mcpTroubleshooting.map((entry) => (
                            <Collapsible key={entry.title}>
                                <CollapsibleTrigger className="group flex w-full items-center justify-between gap-3 py-3 text-left text-sm font-semibold">
                                    {entry.title}
                                    <ChevronDown
                                        className="size-4 shrink-0 text-muted-foreground transition-transform group-data-[state=open]:rotate-180"
                                        aria-hidden
                                    />
                                </CollapsibleTrigger>
                                <CollapsibleContent className="pb-3 text-sm text-pretty text-muted-foreground">
                                    {entry.body}
                                </CollapsibleContent>
                            </Collapsible>
                        ))}
                    </CardContent>
                </Card>
            </Section>
        </>
    );
}
