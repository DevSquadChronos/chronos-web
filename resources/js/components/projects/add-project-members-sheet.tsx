import { InfiniteScroll, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import UserAvatar from '@/components/user-avatar';
import { useDebouncedValue } from '@/hooks/use-debounced-value';
import { show } from '@/routes/projects';
import { store } from '@/routes/projects/members';
import type { Paginator } from '@/types/pagination';
import type { AvailableMember } from '@/types/projects';

type PageProps = {
    errors: Record<string, string>;
    availableMembers: Paginator<AvailableMember>;
};

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly project: { id: number };
    readonly availableSearch: string | null;
};

export default function AddProjectMembersSheet({
    open,
    onOpenChange,
    organization,
    project,
    availableSearch,
}: Props) {
    const { t } = useTranslation();
    const { errors, availableMembers } = usePage<PageProps>().props;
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
                    reset: ['availableMembers'],
                    preserveState: true,
                    preserveScroll: true,
                    preserveUrl: true,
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

    return (
        <Sheet open={open} onOpenChange={handleOpenChange}>
            <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-md">
                <SheetHeader className="p-6">
                    <SheetTitle>{t('Add members')}</SheetTitle>
                    <SheetDescription>
                        {t(
                            'Only existing workspace members can be added. To invite someone new, add them to the workspace first.',
                        )}
                    </SheetDescription>
                </SheetHeader>

                <div className="flex min-h-0 flex-1 flex-col gap-4 p-6">
                    <Input
                        placeholder={t('Search by name or email')}
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                    />

                    <div className="min-h-0 flex-1 overflow-y-auto">
                        {availableMembers.data.length === 0 ? (
                            <p className="py-4 text-center text-sm text-muted-foreground">
                                {t('No matching workspace members.')}
                            </p>
                        ) : (
                            <InfiniteScroll
                                data="availableMembers"
                                as="div"
                                onlyNext
                                preserveUrl
                                buffer={200}
                                className="space-y-1"
                                loading={
                                    <div className="flex justify-center py-4">
                                        <Spinner />
                                    </div>
                                }
                            >
                                {availableMembers.data.map((member) => (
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
                                            checked={selected.includes(
                                                member.id,
                                            )}
                                            onCheckedChange={(checked) =>
                                                toggle(
                                                    member.id,
                                                    checked === true,
                                                )
                                            }
                                        />
                                    </label>
                                ))}
                            </InfiniteScroll>
                        )}
                    </div>

                    {showError && <InputError message={errors.user_ids} />}
                </div>

                <SheetFooter>
                    <Button
                        type="button"
                        variant="outline-neutral"
                        onClick={() => handleOpenChange(false)}
                    >
                        {t('Cancel')}
                    </Button>
                    <Button
                        type="button"
                        disabled={selected.length === 0 || processing}
                        onClick={submit}
                    >
                        {processing && <Spinner />}
                        {selected.length > 0
                            ? t('Add {{count}} members', {
                                  count: selected.length,
                              })
                            : t('Add members')}
                    </Button>
                </SheetFooter>
            </SheetContent>
        </Sheet>
    );
}
