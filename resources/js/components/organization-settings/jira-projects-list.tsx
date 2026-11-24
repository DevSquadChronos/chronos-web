import { Info, RefreshCw, Search, TriangleAlert } from 'lucide-react';
import { useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import type { ComboboxGroup } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import type {
    ChronosProjectOption,
    JiraConnectionProps,
    JiraProjectRow,
} from '@/types/jira';

type StatusFilter = 'all' | 'unlinked' | 'linked';

type Props = {
    readonly jira: JiraConnectionProps;
    readonly projects: JiraProjectRow[];
    readonly chronosProjects: ChronosProjectOption[];
    readonly syncing: boolean;
    readonly linkingId: number | null;
    readonly ratingId: number | null;
    readonly onSync: () => void;
    readonly onLink: (
        project: JiraProjectRow,
        projectId: number | null,
    ) => void;
    readonly onUpdateRate: (
        project: JiraProjectRow,
        hoursPerPoint: number | null,
    ) => void;
};

function RateCell({
    project,
    disabled,
    onUpdateRate,
}: Readonly<{
    project: JiraProjectRow;
    disabled: boolean;
    onUpdateRate: (
        project: JiraProjectRow,
        hoursPerPoint: number | null,
    ) => void;
}>) {
    const { t } = useTranslation();
    const stored =
        project.hoursPerPoint === null ? '' : String(project.hoursPerPoint);
    const [value, setValue] = useState(stored);

    if (project.chronosProjectId === null) {
        return <span className="text-sm text-muted-foreground">—</span>;
    }

    function commit() {
        const trimmed = value.trim();
        const next = trimmed === '' ? null : Number(trimmed);

        if (next !== null && (Number.isNaN(next) || next <= 0)) {
            setValue(stored);

            return;
        }

        if (next === project.hoursPerPoint) {
            return;
        }

        onUpdateRate(project, next);
    }

    return (
        <Input
            type="number"
            inputMode="decimal"
            min="0.01"
            step="0.25"
            size="sm"
            placeholder={t('orgSettings.jiraProjects.defaultRate')}
            aria-label={t('orgSettings.jiraProjects.hoursPerPointLabel', {
                name: project.name,
            })}
            value={value}
            disabled={disabled}
            onChange={(event) => setValue(event.target.value)}
            onBlur={commit}
            onKeyDown={(event) => {
                if (event.key === 'Enter') {
                    event.currentTarget.blur();
                }
            }}
            className="w-24"
        />
    );
}

const SKELETON_ROWS = ['first', 'second', 'third'];

function EmptyState({
    title,
    description,
    children,
}: Readonly<{
    title: string;
    description: string;
    children: ReactNode;
}>) {
    return (
        <div className="flex flex-col items-center gap-3 rounded-lg border py-8 text-center">
            <div className="space-y-1">
                <h3 className="font-medium">{title}</h3>
                <p className="max-w-md text-sm text-pretty text-muted-foreground">
                    {description}
                </p>
            </div>
            {children}
        </div>
    );
}

export default function JiraProjectsList({
    jira,
    projects,
    chronosProjects,
    syncing,
    linkingId,
    ratingId,
    onSync,
    onLink,
    onUpdateRate,
}: Props) {
    const { t } = useTranslation();
    const [status, setStatus] = useState<StatusFilter>('all');
    const [search, setSearch] = useState('');
    const firstSyncRunning =
        jira.syncStatus === 'running' && jira.lastSyncedAt === null;

    const unlinkedCount = useMemo(
        () =>
            projects.filter((project) => project.chronosProjectId === null)
                .length,
        [projects],
    );
    const linkedCount = projects.length - unlinkedCount;

    const visibleProjects = useMemo(() => {
        const term = search.trim().toLowerCase();

        return projects.filter((project) => {
            const linked = project.chronosProjectId !== null;

            if (status === 'linked' && !linked) {
                return false;
            }

            if (status === 'unlinked' && linked) {
                return false;
            }

            return (
                term === '' ||
                project.name.toLowerCase().includes(term) ||
                project.key.toLowerCase().includes(term)
            );
        });
    }, [projects, status, search]);

    const pickerGroups = useMemo<ComboboxGroup[]>(
        () =>
            [
                {
                    heading: t('orgSettings.jiraProjects.groups.projects'),
                    options: chronosProjects.filter(
                        (option) => !option.archived,
                    ),
                },
                {
                    heading: t('orgSettings.jiraProjects.groups.archived'),
                    options: chronosProjects.filter(
                        (option) => option.archived,
                    ),
                },
            ]
                .filter((group) => group.options.length > 0)
                .map((group) => ({
                    heading: group.heading,
                    options: group.options.map((option) => ({
                        value: String(option.id),
                        label: option.name,
                    })),
                })),
        [chronosProjects, t],
    );

    const narrowed = status !== 'all' || search.trim() !== '';

    function clearFilters() {
        setStatus('all');
        setSearch('');
    }

    return (
        <section className="flex flex-col gap-4">
            <div className="flex flex-col gap-1">
                <h2 className="text-lg font-semibold">
                    {t('orgSettings.jiraProjects.title')}
                </h2>
                <p className="text-sm text-muted-foreground">
                    {firstSyncRunning
                        ? t('common.loading')
                        : t('orgSettings.jiraProjects.summary', {
                              count: projects.length,
                              linked: linkedCount,
                              unlinked: unlinkedCount,
                          })}
                </p>
            </div>

            {firstSyncRunning && (
                <ul className="flex flex-col gap-3" aria-busy>
                    {SKELETON_ROWS.map((row) => (
                        <li key={row}>
                            <Skeleton className="h-10 w-full" />
                        </li>
                    ))}
                </ul>
            )}

            {!firstSyncRunning && projects.length === 0 && (
                <EmptyState
                    title={t('orgSettings.jiraProjects.emptyTitle')}
                    description={t(
                        'orgSettings.jiraProjects.emptyDescription',
                        { site: jira.site },
                    )}
                >
                    <Button
                        type="button"
                        variant="outline-neutral"
                        size="sm"
                        disabled={syncing}
                        onClick={onSync}
                    >
                        <RefreshCw />
                        {syncing ? t('misc.syncing') : t('misc.syncNow')}
                    </Button>
                </EmptyState>
            )}

            {!firstSyncRunning && projects.length > 0 && (
                <>
                    {unlinkedCount > 0 && (
                        <div
                            role="status"
                            className="flex flex-col gap-3 rounded-lg border border-amber-200 bg-amber-50 p-4 text-amber-900 @min-[640px]:flex-row @min-[640px]:items-center dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
                        >
                            <TriangleAlert
                                className="size-5 shrink-0 text-amber-600 dark:text-amber-400"
                                aria-hidden
                            />
                            <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                                <p className="font-medium">
                                    {t(
                                        'orgSettings.jiraProjects.unlinkedTitle',
                                        { count: unlinkedCount },
                                    )}
                                </p>
                                <p className="text-sm text-pretty">
                                    {t(
                                        'orgSettings.jiraProjects.unlinkedDescription',
                                    )}
                                </p>
                            </div>
                            {status !== 'unlinked' && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    className="self-start text-amber-800 hover:bg-amber-100 hover:text-amber-900 @min-[640px]:self-center dark:text-amber-200 dark:hover:bg-amber-900/50 dark:hover:text-amber-100"
                                    onClick={() => setStatus('unlinked')}
                                >
                                    {t(
                                        'orgSettings.jiraProjects.showUnlinked',
                                    )}{' '}
                                </Button>
                            )}
                        </div>
                    )}

                    <div className="flex flex-col gap-3 @min-[640px]:flex-row @min-[640px]:items-center @min-[640px]:justify-between">
                        <div className="flex flex-wrap items-center gap-3">
                            <Tabs
                                value={status}
                                onValueChange={(value) =>
                                    setStatus(value as StatusFilter)
                                }
                            >
                                <TabsList
                                    aria-label={t(
                                        'orgSettings.jiraProjects.filtersLabel',
                                    )}
                                >
                                    <TabsTrigger value="all">
                                        {t(
                                            'orgSettings.jiraProjects.filterAll',
                                        )}
                                    </TabsTrigger>
                                    <TabsTrigger value="unlinked">
                                        {t(
                                            'orgSettings.jiraProjects.filterUnlinked',
                                            { total: unlinkedCount },
                                        )}
                                    </TabsTrigger>
                                    <TabsTrigger value="linked">
                                        {t(
                                            'orgSettings.jiraProjects.filterLinked',
                                        )}{' '}
                                    </TabsTrigger>
                                </TabsList>
                            </Tabs>
                            {narrowed && (
                                <span className="text-sm text-muted-foreground tabular-nums">
                                    {t('orgSettings.jiraProjects.showingOf', {
                                        shown: visibleProjects.length,
                                        total: projects.length,
                                    })}
                                </span>
                            )}
                        </div>

                        <Input
                            size="sm"
                            icon={<Search />}
                            placeholder={t(
                                'orgSettings.jiraProjects.searchPlaceholder',
                            )}
                            aria-label={t(
                                'orgSettings.jiraProjects.searchPlaceholder',
                            )}
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            className="w-full @min-[640px]:w-64 @min-[640px]:shrink-0"
                        />
                    </div>

                    {visibleProjects.length === 0 &&
                        (status === 'unlinked' && search.trim() === '' ? (
                            <EmptyState
                                title={t(
                                    'orgSettings.jiraProjects.allLinkedTitle',
                                )}
                                description={t(
                                    'orgSettings.jiraProjects.allLinkedDescription',
                                )}
                            >
                                <Button
                                    type="button"
                                    variant="outline-neutral"
                                    size="sm"
                                    onClick={clearFilters}
                                >
                                    {t('orgSettings.jiraProjects.showAll')}
                                </Button>
                            </EmptyState>
                        ) : (
                            <EmptyState
                                title={t(
                                    'orgSettings.jiraProjects.noMatchTitle',
                                )}
                                description={t(
                                    'orgSettings.jiraProjects.noMatchDescription',
                                )}
                            >
                                <Button
                                    type="button"
                                    variant="outline-neutral"
                                    size="sm"
                                    onClick={clearFilters}
                                >
                                    {t('orgSettings.jiraProjects.clearFilters')}
                                </Button>
                            </EmptyState>
                        ))}

                    {visibleProjects.length > 0 && (
                        <>
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>
                                            {t(
                                                'orgSettings.jiraProjects.columns.project',
                                            )}
                                        </TableHead>
                                        <TableHead>
                                            {t('common.status')}
                                        </TableHead>
                                        <TableHead>
                                            {t(
                                                'orgSettings.jiraProjects.columns.chronosProject',
                                            )}
                                        </TableHead>
                                        <TableHead>
                                            {t(
                                                'orgSettings.jiraProjects.columns.hoursPerPoint',
                                            )}
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {visibleProjects.map((project) => (
                                        <TableRow key={project.id}>
                                            <TableCell className="whitespace-normal">
                                                <span className="block font-medium break-words">
                                                    {project.name}
                                                </span>
                                                <span className="block text-xs text-muted-foreground">
                                                    {project.key}
                                                </span>
                                            </TableCell>
                                            <TableCell>
                                                <span className="flex items-center gap-2">
                                                    {project.chronosProjectId ===
                                                    null ? (
                                                        <Badge variant="amber">
                                                            {t(
                                                                'orgSettings.jiraProjects.statuses.unlinked',
                                                            )}{' '}
                                                        </Badge>
                                                    ) : (
                                                        <Badge variant="green">
                                                            {t(
                                                                'orgSettings.jiraProjects.statuses.linked',
                                                            )}{' '}
                                                        </Badge>
                                                    )}
                                                    {project.isNew && (
                                                        <Badge variant="primary">
                                                            {t(
                                                                'orgSettings.jiraProjects.statuses.new',
                                                            )}{' '}
                                                        </Badge>
                                                    )}
                                                </span>
                                            </TableCell>
                                            <TableCell>
                                                <Combobox
                                                    label={t(
                                                        'orgSettings.jiraProjects.chronosProjectLabel',
                                                        { name: project.name },
                                                    )}
                                                    allLabel={t(
                                                        'orgSettings.jiraProjects.statuses.unlinked',
                                                    )}
                                                    placeholder={t(
                                                        'orgSettings.jiraProjects.pickProject',
                                                    )}
                                                    emptyText={t(
                                                        'orgSettings.jiraProjects.noChronosMatch',
                                                    )}
                                                    groups={pickerGroups}
                                                    value={
                                                        project.chronosProjectId ===
                                                        null
                                                            ? null
                                                            : String(
                                                                  project.chronosProjectId,
                                                              )
                                                    }
                                                    disabled={
                                                        linkingId === project.id
                                                    }
                                                    onChange={(value) =>
                                                        onLink(
                                                            project,
                                                            value === null
                                                                ? null
                                                                : Number(value),
                                                        )
                                                    }
                                                    size="sm"
                                                    className="w-56"
                                                />
                                            </TableCell>
                                            <TableCell>
                                                <RateCell
                                                    key={`${project.id}-${project.hoursPerPoint ?? 'default'}`}
                                                    project={project}
                                                    disabled={
                                                        ratingId === project.id
                                                    }
                                                    onUpdateRate={onUpdateRate}
                                                />
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>

                            <p className="flex items-center gap-2 text-sm text-muted-foreground">
                                <Info className="size-4 shrink-0" aria-hidden />
                                {t('orgSettings.jiraProjects.hint')}
                            </p>
                        </>
                    )}
                </>
            )}
        </section>
    );
}
