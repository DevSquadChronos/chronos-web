import { router, usePoll } from '@inertiajs/react';
import { Loader2, RefreshCw } from 'lucide-react';
import { useEffect, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { JiraBoardOption, JiraConnection } from '@/types/jira';
import { store as selectBoard } from '@/routes/projects/jira/board';
import { update as updateJiraRate } from '@/routes/projects/jira/rate';
import { store as startSprintImport } from '@/routes/projects/jira/sprintImport';

type Props = {
    readonly organization: { slug: string };
    readonly project: { id: number };
    readonly jira: JiraConnection;
    readonly boards: JiraBoardOption[];
    readonly canManage: boolean;
};

export default function JiraSprintSyncCard({
    organization,
    project,
    jira,
    boards,
    canManage,
}: Props) {
    const isRunning = jira.sync?.status === 'running';
    const [pendingBoardId, setPendingBoardId] = useState<string | null>(null);
    const [isSyncing, setIsSyncing] = useState(false);
    const [hoursPerPoint, setHoursPerPoint] = useState(
        jira.hoursPerPoint !== null ? String(jira.hoursPerPoint) : '',
    );
    const [isSavingRate, setIsSavingRate] = useState(false);
    const [rateErrors, setRateErrors] = useState<Record<string, string>>({});

    const { start, stop } = usePoll(
        2000,
        { only: ['jira'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (isRunning) {
            start();
        } else {
            stop();
        }
    }, [isRunning, start, stop]);

    function handleBoardChange(boardId: string) {
        const board = boards.find((candidate) => candidate.id === boardId);

        if (!board) {
            return;
        }

        setPendingBoardId(boardId);

        router.post(
            selectBoard.url({
                organization: organization.slug,
                project: project.id,
            }),
            { board_id: board.id, board_name: board.name },
            { preserveScroll: true, onFinish: () => setPendingBoardId(null) },
        );
    }

    function handleRateSave() {
        setIsSavingRate(true);
        setRateErrors({});

        router.put(
            updateJiraRate.url({
                organization: organization.slug,
                project: project.id,
            }),
            {
                hours_per_point:
                    hoursPerPoint.trim() === '' ? null : Number(hoursPerPoint),
            },
            {
                preserveScroll: true,
                onError: (errors) =>
                    setRateErrors(errors as Record<string, string>),
                onFinish: () => setIsSavingRate(false),
            },
        );
    }

    function handleSync() {
        setIsSyncing(true);

        router.post(
            startSprintImport.url({
                organization: organization.slug,
                project: project.id,
            }),
            {},
            { preserveScroll: true, onFinish: () => setIsSyncing(false) },
        );
    }

    if (!canManage || jira.status !== 'connected') {
        return null;
    }

    return (
        <Card>
            <CardHeader>
                <CardTitle>Sprint import</CardTitle>
            </CardHeader>

            <CardContent className="grid gap-4">
                <div className="grid gap-2">
                    <Select
                        value={jira.board?.id ?? pendingBoardId ?? ''}
                        onValueChange={handleBoardChange}
                    >
                        <SelectTrigger>
                            <SelectValue placeholder="Select a board" />
                        </SelectTrigger>
                        <SelectContent>
                            {boards.map((board) => (
                                <SelectItem key={board.id} value={board.id}>
                                    {board.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="jira-hours-per-point">
                        Hours per story point
                    </Label>
                    <div className="flex items-start gap-2">
                        <Input
                            id="jira-hours-per-point"
                            type="number"
                            min="0.01"
                            step="0.5"
                            placeholder="2"
                            value={hoursPerPoint}
                            onChange={(event) =>
                                setHoursPerPoint(event.target.value)
                            }
                            aria-invalid={Boolean(rateErrors.hours_per_point)}
                            className="w-28"
                        />
                        <Button
                            type="button"
                            variant="outline"
                            onClick={handleRateSave}
                            disabled={isSavingRate}
                        >
                            {isSavingRate && (
                                <Loader2 className="size-4 animate-spin" />
                            )}
                            Save
                        </Button>
                    </div>
                    <InputError message={rateErrors.hours_per_point} />
                    <p className="text-xs text-muted-foreground">
                        Converts story points into a task estimate on sync, when
                        the Jira issue has no time estimate. Leave empty to use
                        the default (2h).
                    </p>
                </div>

                <Button
                    type="button"
                    onClick={handleSync}
                    disabled={!jira.board || isRunning || isSyncing}
                    className="w-fit"
                >
                    {isRunning ? (
                        <Loader2 className="size-4 animate-spin" />
                    ) : (
                        <RefreshCw className="size-4" />
                    )}
                    {isRunning ? 'Syncing…' : 'Sync sprint'}
                </Button>

                {jira.sync?.status === 'failed' && jira.sync.error && (
                    <p className="text-sm text-destructive">
                        {jira.sync.error}
                    </p>
                )}

                {jira.sync?.status === 'completed' && jira.sync.summary && (
                    <p className="text-sm text-muted-foreground">
                        Last sync: {jira.sync.summary.imported} imported,{' '}
                        {jira.sync.summary.skipped} already existed.
                    </p>
                )}
            </CardContent>
        </Card>
    );
}
