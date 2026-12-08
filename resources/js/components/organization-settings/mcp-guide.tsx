import { Check, ChevronDown, Eye, Pencil } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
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
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import {
    mcpHowItWorks,
    mcpLimits,
    mcpToolAreas,
    mcpTroubleshooting,
} from '@/lib/mcp';

type ToolFilter = 'all' | 'read' | 'write';

const allTools = mcpToolAreas.flatMap((area) => area.tools);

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
    const { t } = useTranslation();

    return (
        <Section
            title={t('How it works')}
            lead={t(
                'Your assistant talks to one Chronos endpoint. You sign in once, and every call runs as you, with the same permissions you have in the web app.',
            )}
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
                            {t(step.label)}
                            {connected && (
                                <span className="sr-only"> {t('(done)')}</span>
                            )}
                        </p>
                        <p className="text-xs text-pretty text-muted-foreground">
                            {t(step.description, {
                                organization: organizationName,
                            })}
                        </p>
                    </li>
                ))}
            </ol>
        </Section>
    );
}

export function McpReference({
    tokenLifetimeDays,
}: {
    readonly tokenLifetimeDays: number;
}) {
    const { t } = useTranslation();

    const toolFilters: readonly { value: ToolFilter; label: string }[] = [
        {
            value: 'all',
            label: t('All · {{total}}', { total: allTools.length }),
        },
        {
            value: 'read',
            label: t('Read only · {{total}}', {
                total: allTools.filter((tool) => tool.type === 'read').length,
            }),
        },
        {
            value: 'write',
            label: t('Makes changes · {{total}}', {
                total: allTools.filter((tool) => tool.type === 'write').length,
            }),
        },
    ];

    const [filter, setFilter] = useState<ToolFilter>('all');
    const areas = mcpToolAreas
        .map((area) => ({
            ...area,
            tools: area.tools.filter(
                (tool) => filter === 'all' || tool.type === filter,
            ),
        }))
        .filter((area) => area.tools.length > 0);

    return (
        <>
            <Section
                title={t('Your tools')}
                lead={t(
                    '{{total}} tools, by area. Read tools return only what you already see in Chronos; write tools act on your own timer and entries.',
                    { total: allTools.length },
                )}
            >
                <Tabs
                    value={filter}
                    onValueChange={(value) => setFilter(value as ToolFilter)}
                >
                    <TabsList
                        variant="segment"
                        aria-label={t('Tool type')}
                        className="max-w-full overflow-x-auto"
                    >
                        {toolFilters.map((option) => (
                            <TabsTrigger
                                key={option.value}
                                value={option.value}
                            >
                                {option.label}
                            </TabsTrigger>
                        ))}
                    </TabsList>
                </Tabs>

                {areas.map((area) => (
                    <div key={area.name} className="flex flex-col gap-3">
                        <div className="flex items-center gap-2">
                            <h4 className="text-sm font-semibold">
                                {t(area.name)}
                            </h4>
                            <Badge variant="neutral">{area.tools.length}</Badge>
                        </div>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>{t('Tool')}</TableHead>
                                    <TableHead>{t('What it does')}</TableHead>
                                    <TableHead>{t('Type')}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {area.tools.map((tool) => (
                                    <TableRow key={tool.name}>
                                        <TableCell className="font-mono text-xs">
                                            {tool.name}
                                        </TableCell>
                                        <TableCell className="min-w-64 whitespace-normal text-muted-foreground">
                                            {t(tool.description)}
                                        </TableCell>
                                        <TableCell>
                                            {tool.type === 'read' ? (
                                                <Badge variant="neutral">
                                                    <Eye aria-hidden />
                                                    {t('Read')}
                                                </Badge>
                                            ) : (
                                                <Badge variant="primary">
                                                    <Pencil aria-hidden />
                                                    {t('Write')}
                                                </Badge>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                ))}
            </Section>

            <Section
                title={t('Limits and safety')}
                lead={t(
                    'What your assistant can and can’t do with your connection.',
                )}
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
                                        {t(limit.title)}
                                    </p>
                                    <p className="text-sm text-pretty text-muted-foreground">
                                        {t(limit.body, {
                                            tokenDays: tokenLifetimeDays,
                                        })}
                                    </p>
                                </div>
                            </CardContent>
                        </Card>
                    ))}
                </div>
            </Section>

            <Section
                title={t('Troubleshooting')}
                lead={t('The usual fixes, in the order people need them.')}
            >
                <Card>
                    <CardContent className="flex flex-col divide-y py-0">
                        {mcpTroubleshooting.map((entry) => (
                            <Collapsible key={entry.title}>
                                <CollapsibleTrigger className="group flex w-full items-center justify-between gap-3 py-3 text-left text-sm font-semibold">
                                    {t(entry.title)}
                                    <ChevronDown
                                        className="size-4 shrink-0 text-muted-foreground transition-transform group-data-[state=open]:rotate-180"
                                        aria-hidden
                                    />
                                </CollapsibleTrigger>
                                <CollapsibleContent className="pb-3 text-sm text-pretty text-muted-foreground">
                                    {t(entry.body, {
                                        tokenDays: tokenLifetimeDays,
                                    })}
                                </CollapsibleContent>
                            </Collapsible>
                        ))}
                    </CardContent>
                </Card>
            </Section>
        </>
    );
}
