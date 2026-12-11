import { ArrowDown, ArrowUp, ChevronsUpDown } from 'lucide-react';
import { useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import ExpandButton from '@/components/expand-button';
import UserAvatar from '@/components/user-avatar';
import {
    AVATAR_INITIALS_CLASSES,
    TABLE_HEAD_BAND_CLASSES,
    formatDashboardDuration,
} from '@/lib/dashboard';
import { useFormat } from '@/lib/format';
import { colorForProjectRank } from '@/lib/project-colors';
import { formatPercentage } from '@/lib/reports';
import { cn } from '@/lib/utils';
import type {
    HoursByProject,
    HoursByProjectPerson,
    HoursByProjectPersonProject,
    HoursByProjectPersonRow,
    HoursByProjectProject,
} from '@/types/reports';

export type HoursByProjectGrouping = 'project' | 'person';

export type HeadSort = {
    readonly direction: 'asc' | 'desc' | null;
    readonly onToggle: () => void;
};

export type HeadLabel = {
    readonly label: string;
    readonly end?: boolean;
    readonly sort?: HeadSort;
};

const FRAME_CLASSES =
    'overflow-hidden rounded-2xl border border-border bg-card';

export const ROW_BASE_CLASSES = 'grid items-center gap-x-6 px-6 tabular-nums';

const PROJECT_COLUMNS =
    'grid-cols-[24px_minmax(200px,1.2fr)_minmax(0,0.5fr)_minmax(0,0.8fr)_minmax(200px,2fr)]';

const PERSON_COLUMNS =
    'grid-cols-[24px_minmax(200px,1.4fr)_minmax(0,0.6fr)_minmax(0,1fr)_minmax(160px,1fr)]';

const NESTED_COLUMNS =
    'grid-cols-[minmax(180px,1.4fr)_minmax(0,0.8fr)_minmax(140px,1fr)]';

const HEAD_CELL_CLASSES =
    'flex min-w-0 truncate text-[#e7e3f0] dark:text-[#f2f0f7]';

const BODY_ROW_CLASSES =
    'min-h-[52px] py-2 text-[13px]/[18px] font-medium text-body transition-colors not-last:border-b not-last:border-divider';

const ENTER_CLASSES =
    'motion-safe:animate-in motion-safe:fade-in-40 motion-safe:slide-in-from-bottom-1 motion-safe:duration-200 motion-safe:fill-mode-backwards';

const MAX_STAGGERED_ROWS = 8;
const STAGGER_STEP_MS = 20;

const HOVER_CLASSES = 'hover:bg-muted/60 dark:hover:bg-white/[0.04]';

const EXPANDED_CLASSES = 'bg-accent/60 dark:bg-accent';

function enterDelay(index: number) {
    return {
        animationDelay: `${Math.min(index, MAX_STAGGERED_ROWS) * STAGGER_STEP_MS}ms`,
    };
}

type ColorOf = (projectId: number) => string;

type Props = {
    readonly data: Readonly<HoursByProject>;
    readonly groupBy: HoursByProjectGrouping;
};

function ShareBar({
    percent,
    colorClass,
}: {
    readonly percent: number;
    readonly colorClass: string;
}) {
    const { locale } = useFormat();

    return (
        <span className="flex items-center gap-2">
            <span
                aria-hidden="true"
                className="relative block h-1.5 min-w-20 flex-1 rounded-full bg-muted"
            >
                <span
                    className={cn(
                        'absolute inset-y-0 left-0 origin-left rounded-full motion-safe:animate-grow',
                        colorClass,
                    )}
                    style={{ width: `${Math.min(100, percent)}%` }}
                />
            </span>
            <span className="min-w-[3ch] text-right text-body tabular-nums">
                {percent === 0
                    ? `<${formatPercentage(1, locale)}`
                    : formatPercentage(percent, locale)}
            </span>
        </span>
    );
}

function ProjectLabel({
    name,
    colorClass,
}: {
    readonly name: string;
    readonly colorClass: string;
}) {
    return (
        <span className="flex min-w-0 items-center gap-2">
            <span
                aria-hidden="true"
                className={cn('size-2 shrink-0 rounded-[2px]', colorClass)}
            />
            <span className="truncate">{name}</span>
        </span>
    );
}

function PersonLabel({
    person,
}: {
    readonly person: Readonly<{
        name: string;
        avatar: string | null;
        role: string | null;
    }>;
}) {
    return (
        <span className="flex min-w-0 items-center gap-2">
            <UserAvatar
                user={{ name: person.name, avatar: person.avatar }}
                square
                className="size-8"
                fallbackClassName={cn(AVATAR_INITIALS_CLASSES, 'text-[11px]')}
            />
            <span className="flex min-w-0 flex-col gap-0.5">
                <span className="truncate text-foreground">{person.name}</span>
                {person.role === null ? null : (
                    <span className="truncate text-xs/4 font-medium text-muted-foreground">
                        {person.role}
                    </span>
                )}
            </span>
        </span>
    );
}

function SortButton({
    label,
    sort,
}: {
    readonly label: string;
    readonly sort: HeadSort;
}) {
    const SortIcon =
        sort.direction === null
            ? ChevronsUpDown
            : sort.direction === 'asc'
              ? ArrowUp
              : ArrowDown;

    return (
        <button
            type="button"
            onClick={sort.onToggle}
            className={cn(
                '-mx-1 inline-flex items-center gap-1 rounded-[2px] px-1 py-0.5 whitespace-nowrap uppercase transition-colors hover:text-white focus-visible:ring-2 focus-visible:ring-electric focus-visible:outline-none',
                sort.direction === null
                    ? 'text-[#e7e3f0] dark:text-[#f2f0f7]'
                    : 'text-white dark:text-[#f2f0f7]',
            )}
        >
            {label}
            <SortIcon
                aria-hidden="true"
                className={cn(
                    'size-3',
                    sort.direction === null &&
                        'text-[#9ea4ba] dark:text-thistle',
                )}
            />
        </button>
    );
}

export function HeadRow({
    columns,
    labels,
    hasToggle = true,
}: {
    readonly columns: string;
    readonly labels: readonly HeadLabel[];
    readonly hasToggle?: boolean;
}) {
    return (
        <div
            role="row"
            className={cn(
                ROW_BASE_CLASSES,
                columns,
                TABLE_HEAD_BAND_CLASSES,
                'h-11 text-xs/4 font-bold tracking-[0.04em] uppercase',
            )}
        >
            {hasToggle ? <div role="presentation" /> : null}
            {labels.map(({ label, end, sort }) => (
                <div
                    key={label}
                    role="columnheader"
                    aria-sort={
                        sort?.direction === 'asc'
                            ? 'ascending'
                            : sort?.direction === 'desc'
                              ? 'descending'
                              : undefined
                    }
                    className={cn(HEAD_CELL_CLASSES, end && 'justify-end')}
                >
                    {sort === undefined ? (
                        label
                    ) : (
                        <SortButton label={label} sort={sort} />
                    )}
                </div>
            ))}
        </div>
    );
}

export function NestedTable({
    caption,
    labels,
    children,
}: {
    readonly caption: string;
    readonly labels: readonly { label: string; end?: boolean }[];
    readonly children: ReactNode;
}) {
    return (
        <div
            role="table"
            aria-label={caption}
            className="ml-12 overflow-hidden rounded-xl border border-border bg-card"
        >
            <div role="rowgroup">
                <HeadRow
                    columns={NESTED_COLUMNS}
                    hasToggle={false}
                    labels={labels}
                />
            </div>
            <div role="rowgroup">{children}</div>
        </div>
    );
}

export function DetailRow({
    panelId,
    children,
}: {
    readonly panelId: string;
    readonly children: ReactNode;
}) {
    return (
        <div
            id={panelId}
            role="row"
            className={cn(
                'px-6 py-3 not-last:border-b not-last:border-divider',
                ENTER_CLASSES,
                EXPANDED_CLASSES,
            )}
        >
            <div role="cell">{children}</div>
        </div>
    );
}

export function NestedRow({ children }: { readonly children: ReactNode }) {
    return (
        <div
            role="row"
            className={cn(
                ROW_BASE_CLASSES,
                NESTED_COLUMNS,
                'min-h-11 py-1.5 text-[13px]/[18px] font-medium text-body not-last:border-b not-last:border-divider',
            )}
        >
            {children}
        </div>
    );
}

function Tracked({ seconds }: { readonly seconds: number }) {
    const { locale } = useFormat();

    return (
        <div
            role="cell"
            className="text-right font-bold whitespace-nowrap text-foreground"
        >
            {formatDashboardDuration(seconds, locale)}
        </div>
    );
}

function ProjectPersonRow({
    person,
    colorClass,
}: {
    readonly person: Readonly<HoursByProjectPerson>;
    readonly colorClass: string;
}) {
    return (
        <NestedRow>
            <div role="cell" className="min-w-0">
                <PersonLabel person={person} />
            </div>
            <Tracked seconds={person.seconds} />
            <div role="cell">
                <ShareBar percent={person.share} colorClass={colorClass} />
            </div>
        </NestedRow>
    );
}

function PersonProjectRow({
    project,
    colorClass,
}: {
    readonly project: Readonly<HoursByProjectPersonProject>;
    readonly colorClass: string;
}) {
    return (
        <NestedRow>
            <div role="cell" className="min-w-0">
                <ProjectLabel name={project.name} colorClass={colorClass} />
            </div>
            <Tracked seconds={project.seconds} />
            <div role="cell">
                <ShareBar percent={project.share} colorClass={colorClass} />
            </div>
        </NestedRow>
    );
}

function ProjectGroupRows({
    project,
    colorClass,
    expanded,
    index,
    onToggle,
}: {
    readonly project: Readonly<HoursByProjectProject>;
    readonly colorClass: string;
    readonly expanded: boolean;
    readonly index: number;
    readonly onToggle: () => void;
}) {
    const { t } = useTranslation();
    const panelId = `hours-by-project-project-${project.id}`;

    return (
        <>
            <div
                role="row"
                className={cn(
                    ROW_BASE_CLASSES,
                    PROJECT_COLUMNS,
                    BODY_ROW_CLASSES,
                    ENTER_CLASSES,
                    HOVER_CLASSES,
                )}
                style={enterDelay(index)}
            >
                <div role="cell">
                    <ExpandButton
                        panelId={panelId}
                        expanded={expanded}
                        label={project.name}
                        onToggle={onToggle}
                    />
                </div>
                <div role="cell" className="min-w-0">
                    <ProjectLabel name={project.name} colorClass={colorClass} />
                </div>
                <div role="cell" className="text-right">
                    {project.peopleCount}
                </div>
                <Tracked seconds={project.seconds} />
                <div role="cell">
                    <ShareBar percent={project.share} colorClass={colorClass} />
                </div>
            </div>
            {expanded ? (
                <DetailRow panelId={panelId}>
                    <NestedTable
                        caption={t('People on {{name}}', {
                            name: project.name,
                        })}
                        labels={[
                            { label: t('Person') },
                            { label: t('Tracked'), end: true },
                            { label: t('Share of project') },
                        ]}
                    >
                        {project.people.map((person) => (
                            <ProjectPersonRow
                                key={person.id}
                                person={person}
                                colorClass={colorClass}
                            />
                        ))}
                    </NestedTable>
                </DetailRow>
            ) : null}
        </>
    );
}

function PersonGroupRows({
    person,
    colorOf,
    expanded,
    index,
    onToggle,
}: {
    readonly person: Readonly<HoursByProjectPersonRow>;
    readonly colorOf: ColorOf;
    readonly expanded: boolean;
    readonly index: number;
    readonly onToggle: () => void;
}) {
    const { t } = useTranslation();
    const panelId = `hours-by-project-person-${person.id}`;

    return (
        <>
            <div
                role="row"
                className={cn(
                    ROW_BASE_CLASSES,
                    PERSON_COLUMNS,
                    BODY_ROW_CLASSES,
                    ENTER_CLASSES,
                    HOVER_CLASSES,
                )}
                style={enterDelay(index)}
            >
                <div role="cell">
                    <ExpandButton
                        panelId={panelId}
                        expanded={expanded}
                        label={person.name}
                        onToggle={onToggle}
                    />
                </div>
                <div role="cell" className="min-w-0">
                    <PersonLabel person={person} />
                </div>
                <div role="cell" className="text-right">
                    {person.projectCount}
                </div>
                <Tracked seconds={person.seconds} />
                <div role="cell" className="min-w-0">
                    <ProjectLabel
                        name={person.mainProject.name}
                        colorClass={colorOf(person.mainProject.id)}
                    />
                </div>
            </div>
            {expanded ? (
                <DetailRow panelId={panelId}>
                    <NestedTable
                        caption={t('Projects of {{name}}', {
                            name: person.name,
                        })}
                        labels={[
                            { label: t('Project') },
                            { label: t('Tracked'), end: true },
                            { label: t('Share of person') },
                        ]}
                    >
                        {person.projects.map((project) => (
                            <PersonProjectRow
                                key={project.id}
                                project={project}
                                colorClass={colorOf(project.id)}
                            />
                        ))}
                    </NestedTable>
                </DetailRow>
            ) : null}
        </>
    );
}

const TOTAL_ROW_CLASSES =
    'min-h-11 border-t border-input bg-accent py-2 text-sm/5 font-extrabold text-foreground dark:bg-white/[0.06]';

function TotalRow({
    data,
    byProject,
}: {
    readonly data: Readonly<HoursByProject>;
    readonly byProject: boolean;
}) {
    const { t } = useTranslation();
    const { locale } = useFormat();

    return (
        <div
            role="row"
            className={cn(
                ROW_BASE_CLASSES,
                byProject ? PROJECT_COLUMNS : PERSON_COLUMNS,
                TOTAL_ROW_CLASSES,
            )}
        >
            <div role="presentation" />
            <div role="cell">{t('Total')}</div>
            <div role="cell" className="text-right">
                {byProject ? data.peopleCount : null}
            </div>
            <div role="cell" className="text-right whitespace-nowrap">
                {formatDashboardDuration(data.totalSeconds, locale)}
            </div>
            <div role="cell">
                {byProject ? formatPercentage(100, locale) : null}
            </div>
        </div>
    );
}

function TableContent({ data, groupBy }: Props) {
    const { t } = useTranslation();
    const [expanded, setExpanded] = useState<ReadonlySet<number>>(new Set());

    const colorOf = useMemo<ColorOf>(() => {
        const rankById = new Map(
            data.projects.map((project, rank) => [project.id, rank]),
        );

        return (projectId) =>
            colorForProjectRank(
                String(projectId),
                rankById.get(projectId) ?? -1,
            );
    }, [data.projects]);

    const toggle = (id: number) =>
        setExpanded((current) => {
            const next = new Set(current);

            if (!next.delete(id)) {
                next.add(id);
            }

            return next;
        });

    const byProject = groupBy === 'project';

    return (
        <div className="overflow-x-auto">
            <div
                role="table"
                aria-label={t(
                    byProject ? 'Hours by project' : 'Hours by person',
                )}
                className="min-w-170"
            >
                <div role="rowgroup">
                    {byProject ? (
                        <HeadRow
                            columns={PROJECT_COLUMNS}
                            labels={[
                                { label: t('Project') },
                                {
                                    label: t('People'),
                                    end: true,
                                },
                                {
                                    label: t('Tracked'),
                                    end: true,
                                },
                                { label: t('Share') },
                            ]}
                        />
                    ) : (
                        <HeadRow
                            columns={PERSON_COLUMNS}
                            labels={[
                                { label: t('Person') },
                                {
                                    label: t('Projects'),
                                    end: true,
                                },
                                {
                                    label: t('Tracked'),
                                    end: true,
                                },
                                { label: t('Main project') },
                            ]}
                        />
                    )}
                </div>
                <div role="rowgroup">
                    {byProject
                        ? data.projects.map((project, index) => (
                              <ProjectGroupRows
                                  key={project.id}
                                  project={project}
                                  colorClass={colorOf(project.id)}
                                  expanded={expanded.has(project.id)}
                                  index={index}
                                  onToggle={() => toggle(project.id)}
                              />
                          ))
                        : data.people.map((person, index) => (
                              <PersonGroupRows
                                  key={person.id}
                                  person={person}
                                  colorOf={colorOf}
                                  expanded={expanded.has(person.id)}
                                  index={index}
                                  onToggle={() => toggle(person.id)}
                              />
                          ))}
                </div>
                <div role="rowgroup">
                    <TotalRow data={data} byProject={byProject} />
                </div>
            </div>
        </div>
    );
}

export default function HoursByProjectTable({ data, groupBy }: Props) {
    return (
        <div className={FRAME_CLASSES}>
            <TableContent key={groupBy} data={data} groupBy={groupBy} />
        </div>
    );
}
