import { ChevronRight } from 'lucide-react';
import { useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import SyncStatusBadge from '@/components/reports/hours-by-project/sync-status-badge';
import UserAvatar from '@/components/user-avatar';
import {
    AVATAR_INITIALS_CLASSES,
    TABLE_HEAD_BAND_CLASSES,
    formatDashboardDuration,
} from '@/lib/dashboard';
import { colorForProjectRank } from '@/lib/project-colors';
import { formatPending } from '@/lib/reports';
import { cn } from '@/lib/utils';
import type {
    HoursByProject,
    HoursByProjectPerson,
    HoursByProjectPersonProject,
    HoursByProjectPersonRow,
    HoursByProjectProject,
} from '@/types/reports';

export type HoursByProjectGrouping = 'project' | 'person';

const FRAME_CLASSES =
    'overflow-hidden rounded-2xl border border-border bg-card';

export const ROW_BASE_CLASSES = 'grid items-center gap-x-6 px-6 tabular-nums';

const PROJECT_COLUMNS =
    'grid-cols-[24px_minmax(180px,1.4fr)_minmax(0,0.6fr)_minmax(0,1fr)_minmax(110px,1fr)_minmax(140px,1fr)]';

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

const ZEBRA_CLASSES = 'bg-muted/45 dark:bg-white/[0.025]';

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
    return (
        <span className="flex items-center gap-2">
            <span
                aria-hidden="true"
                className="relative block h-1.5 w-[72px] shrink-0 rounded-full bg-muted"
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
                {percent === 0 ? '<1%' : `${percent}%`}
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

function ExpandButton({
    panelId,
    expanded,
    label,
    onToggle,
}: {
    readonly panelId: string;
    readonly expanded: boolean;
    readonly label: string;
    readonly onToggle: () => void;
}) {
    return (
        <button
            type="button"
            aria-expanded={expanded}
            aria-controls={panelId}
            aria-label={`${expanded ? 'Collapse' : 'Expand'} ${label}`}
            onClick={onToggle}
            className="flex size-6 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        >
            <ChevronRight
                aria-hidden="true"
                className={cn(
                    'size-4 transition-transform motion-reduce:transition-none',
                    expanded && 'rotate-90',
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
    readonly labels: readonly { label: string; end?: boolean }[];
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
            {labels.map(({ label, end }) => (
                <div
                    key={label}
                    role="columnheader"
                    className={cn(HEAD_CELL_CLASSES, end && 'justify-end')}
                >
                    {label}
                </div>
            ))}
        </div>
    );
}

function NestedTable({
    caption,
    firstColumn,
    shareColumn,
    children,
}: {
    readonly caption: string;
    readonly firstColumn: string;
    readonly shareColumn: string;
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
                    labels={[
                        { label: firstColumn },
                        { label: 'Tracked', end: true },
                        { label: shareColumn },
                    ]}
                />
            </div>
            <div role="rowgroup">{children}</div>
        </div>
    );
}

function DetailRow({
    panelId,
    zebra,
    children,
}: {
    readonly panelId: string;
    readonly zebra: boolean;
    readonly children: ReactNode;
}) {
    return (
        <div
            id={panelId}
            role="row"
            className={cn(
                'border-b border-divider px-6 pt-1 pb-4',
                ENTER_CLASSES,
                zebra && ZEBRA_CLASSES,
            )}
        >
            <div role="cell">{children}</div>
        </div>
    );
}

function NestedRow({ children }: { readonly children: ReactNode }) {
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
    return (
        <div
            role="cell"
            className="text-right font-bold whitespace-nowrap text-foreground"
        >
            {formatDashboardDuration(seconds)}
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
    const panelId = `hours-by-project-project-${project.id}`;
    const zebra = index % 2 === 1;

    return (
        <>
            <div
                role="row"
                className={cn(
                    ROW_BASE_CLASSES,
                    PROJECT_COLUMNS,
                    BODY_ROW_CLASSES,
                    ENTER_CLASSES,
                    zebra && ZEBRA_CLASSES,
                    expanded && 'border-b-0!',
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
                <div role="cell">
                    <SyncStatusBadge
                        status={project.sync.status}
                        pendingSeconds={project.sync.pendingSeconds}
                    />
                </div>
            </div>
            {expanded ? (
                <DetailRow panelId={panelId} zebra={zebra}>
                    <NestedTable
                        caption={`People on ${project.name}`}
                        firstColumn="Person"
                        shareColumn="Share of project"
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
    const panelId = `hours-by-project-person-${person.id}`;
    const zebra = index % 2 === 1;

    return (
        <>
            <div
                role="row"
                className={cn(
                    ROW_BASE_CLASSES,
                    PERSON_COLUMNS,
                    BODY_ROW_CLASSES,
                    ENTER_CLASSES,
                    zebra && ZEBRA_CLASSES,
                    expanded && 'border-b-0!',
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
                <DetailRow panelId={panelId} zebra={zebra}>
                    <NestedTable
                        caption={`Projects of ${person.name}`}
                        firstColumn="Project"
                        shareColumn="Share of person"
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
            <div role="cell">Total</div>
            <div role="cell" className="text-right">
                {byProject ? data.peopleCount : null}
            </div>
            <div role="cell" className="text-right whitespace-nowrap">
                {formatDashboardDuration(data.totalSeconds)}
            </div>
            {byProject ? (
                <>
                    <div role="cell">100%</div>
                    <div role="cell" className="whitespace-nowrap">
                        {formatPending(data.pendingSeconds)}
                    </div>
                </>
            ) : (
                <div role="cell" />
            )}
        </div>
    );
}

function TableContent({ data, groupBy }: Props) {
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
                aria-label={`Hours by ${byProject ? 'project' : 'person'}`}
                className="min-w-[680px]"
            >
                <div role="rowgroup">
                    {byProject ? (
                        <HeadRow
                            columns={PROJECT_COLUMNS}
                            labels={[
                                { label: 'Project' },
                                { label: 'People', end: true },
                                { label: 'Tracked', end: true },
                                { label: 'Share' },
                                { label: 'OS hub sync' },
                            ]}
                        />
                    ) : (
                        <HeadRow
                            columns={PERSON_COLUMNS}
                            labels={[
                                { label: 'Person' },
                                { label: 'Projects', end: true },
                                { label: 'Tracked', end: true },
                                { label: 'Main project' },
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
