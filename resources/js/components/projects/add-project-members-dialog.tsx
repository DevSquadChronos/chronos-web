import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { MouseEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Pagination,
    PaginationContent,
    PaginationItem,
    PaginationNext,
    PaginationPrevious,
} from '@/components/ui/pagination';
import { Spinner } from '@/components/ui/spinner';
import UserAvatar from '@/components/user-avatar';
import { useDebouncedValue } from '@/hooks/use-debounced-value';
import { show } from '@/routes/projects';
import { store } from '@/routes/projects/members';
import type { Paginator } from '@/types/pagination';
import type { AvailableMember } from '@/types/projects';

type PageProps = {
    errors: Record<string, string>;
};

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly project: { id: number };
    readonly availableMembers: Paginator<AvailableMember>;
    readonly availableSearch: string | null;
};

export default function AddProjectMembersDialog({
    open,
    onOpenChange,
    organization,
    project,
    availableMembers,
    availableSearch,
}: Props) {
    const { errors } = usePage<PageProps>().props;
    const [selected, setSelected] = useState<number[]>([]);
    const [processing, setProcessing] = useState(false);
    const [showError, setShowError] = useState(false);
    const [search, setSearch] = useDebouncedValue(
        availableSearch ?? '',
        (value) => {
            router.get(
                show.url({
                    organization: organization.slug,
                    project: project.id,
                }),
                { availableSearch: value || null },
                {
                    only: ['availableMembers', 'availableSearch'],
                    preserveState: true,
                    preserveScroll: true,
                    replace: true,
                },
            );
        },
    );

    function handleOpenChange(nextOpen: boolean) {
        if (!nextOpen) {
            setSelected([]);
            setSearch('');
            setShowError(false);
        }

        onOpenChange(nextOpen);
    }

    function goToPage(event: MouseEvent, url: string | null) {
        event.preventDefault();

        if (!url) {
            return;
        }

        router.visit(url, {
            only: ['availableMembers'],
            preserveScroll: true,
            preserveState: true,
        });
    }

    function toggle(memberId: number, checked: boolean) {
        setSelected((current) =>
            checked
                ? [...current, memberId]
                : current.filter((id) => id !== memberId),
        );
    }

    function submit() {
        setProcessing(true);
        setShowError(false);

        router.post(
            store.url({ organization: organization.slug, project: project.id }),
            { user_ids: selected },
            {
                preserveScroll: true,
                onSuccess: () => {
                    handleOpenChange(false);
                },
                onError: () => setShowError(true),
                onFinish: () => setProcessing(false),
            },
        );
    }

    const previousLink = availableMembers.links.find((link) =>
        link.label.includes('Previous'),
    );
    const nextLink = availableMembers.links.find((link) =>
        link.label.includes('Next'),
    );

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Add members</DialogTitle>
                    <DialogDescription>
                        Only existing workspace members can be added. To invite
                        someone new, add them to the workspace first.
                    </DialogDescription>
                </DialogHeader>

                <Input
                    placeholder="Search by name or email"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                />

                <div className="max-h-64 space-y-1 overflow-y-auto">
                    {availableMembers.data.length === 0 ? (
                        <p className="py-4 text-center text-sm text-muted-foreground">
                            No matching workspace members.
                        </p>
                    ) : (
                        availableMembers.data.map((member) => (
                            <label
                                key={member.id}
                                className="flex cursor-pointer items-center justify-between gap-3 rounded-lg px-2 py-2 hover:bg-muted/60"
                            >
                                <div className="flex items-center gap-3">
                                    <UserAvatar user={member} />
                                    <div>
                                        <p className="text-sm font-medium">
                                            {member.name}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {member.email}
                                        </p>
                                    </div>
                                </div>

                                <Checkbox
                                    checked={selected.includes(member.id)}
                                    onCheckedChange={(checked) =>
                                        toggle(member.id, checked === true)
                                    }
                                />
                            </label>
                        ))
                    )}
                </div>

                {availableMembers.last_page > 1 && (
                    <div className="flex items-center justify-between">
                        <p className="text-sm text-muted-foreground">
                            Page {availableMembers.current_page} of{' '}
                            {availableMembers.last_page}
                        </p>
                        <Pagination className="mx-0 w-fit">
                            <PaginationContent>
                                <PaginationItem>
                                    <PaginationPrevious
                                        href={previousLink?.url ?? '#'}
                                        aria-disabled={!previousLink?.url}
                                        className={
                                            previousLink?.url
                                                ? undefined
                                                : 'pointer-events-none opacity-50'
                                        }
                                        onClick={(event) =>
                                            goToPage(
                                                event,
                                                previousLink?.url ?? null,
                                            )
                                        }
                                    />
                                </PaginationItem>
                                <PaginationItem>
                                    <PaginationNext
                                        href={nextLink?.url ?? '#'}
                                        aria-disabled={!nextLink?.url}
                                        className={
                                            nextLink?.url
                                                ? undefined
                                                : 'pointer-events-none opacity-50'
                                        }
                                        onClick={(event) =>
                                            goToPage(
                                                event,
                                                nextLink?.url ?? null,
                                            )
                                        }
                                    />
                                </PaginationItem>
                            </PaginationContent>
                        </Pagination>
                    </div>
                )}

                {showError && <InputError message={errors.user_ids} />}

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => handleOpenChange(false)}
                    >
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        disabled={selected.length === 0 || processing}
                        onClick={submit}
                    >
                        {processing && <Spinner />}
                        Add {selected.length > 0 ? selected.length : ''} member
                        {selected.length === 1 ? '' : 's'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
