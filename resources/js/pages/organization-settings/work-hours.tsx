import { Form, Head, router, usePage } from '@inertiajs/react';
import WorkHoursController from '@/actions/App/Http/Controllers/Settings/WorkHoursController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import UserAvatar from '@/components/user-avatar';
import type { Organization } from '@/types';

type Member = {
    userId: number;
    name: string;
    avatar: string | null;
    role: string;
    expectedWeeklyHours: number | null;
};

type PageProps = {
    expectedWeeklyHours: number;
    members: Member[];
    organizations: Organization[];
    currentOrganizationId: number | null;
};

function HoursInput({
    id,
    defaultValue,
    placeholder,
}: Readonly<{ id: string; defaultValue?: number; placeholder?: string }>) {
    return (
        <Input
            id={id}
            name="expected_weekly_hours"
            type="number"
            inputMode="decimal"
            min={0}
            max={80}
            step={0.5}
            required
            defaultValue={defaultValue}
            placeholder={placeholder}
            size="sm"
            className="w-24"
        />
    );
}

function MemberRow({
    member,
    organization,
    workspaceDefault,
}: Readonly<{
    member: Member;
    organization: string;
    workspaceDefault: number;
}>) {
    const args = { organization, user: member.userId };

    return (
        <li className="flex flex-col gap-3 py-3 @min-[640px]:flex-row @min-[640px]:items-center @min-[640px]:justify-between">
            <div className="flex min-w-0 items-center gap-3">
                <UserAvatar
                    user={{ name: member.name, avatar: member.avatar }}
                    size="sm"
                />
                <div className="min-w-0">
                    <p className="truncate text-sm font-semibold">
                        {member.name}
                    </p>
                    <p className="text-[13px]/[18px] text-muted-foreground">
                        {member.role} ·{' '}
                        {member.expectedWeeklyHours === null
                            ? `Workspace default (${workspaceDefault}h)`
                            : `${member.expectedWeeklyHours}h a week`}
                    </p>
                </div>
            </div>

            <Form
                key={member.expectedWeeklyHours ?? 'default'}
                {...WorkHoursController.updateMember.form(args)}
                options={{ preserveScroll: true }}
                className="flex flex-col gap-1"
            >
                {({ errors, processing }) => (
                    <>
                        <div className="flex flex-wrap items-center gap-2">
                            <Label
                                htmlFor={`hours-${member.userId}`}
                                className="sr-only"
                            >
                                Expected hours a week for {member.name}
                            </Label>
                            <HoursInput
                                id={`hours-${member.userId}`}
                                defaultValue={
                                    member.expectedWeeklyHours ?? undefined
                                }
                                placeholder={String(workspaceDefault)}
                            />
                            <Button variant="outline" disabled={processing}>
                                Save
                            </Button>
                            {member.expectedWeeklyHours === null ? null : (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={() =>
                                        router.visit(
                                            WorkHoursController.destroyMember(
                                                args,
                                            ),
                                            {
                                                preserveScroll: true,
                                            },
                                        )
                                    }
                                >
                                    Use default
                                </Button>
                            )}
                        </div>
                        <InputError message={errors.expected_weekly_hours} />
                    </>
                )}
            </Form>
        </li>
    );
}

export default function WorkHours() {
    const {
        expectedWeeklyHours,
        members,
        organizations,
        currentOrganizationId,
    } = usePage<PageProps>().props;
    const organization =
        organizations.find(
            (candidate) => candidate.id === currentOrganizationId,
        )?.slug ?? '';

    return (
        <>
            <Head title="Work hours" />

            <div className="flex max-w-3xl flex-col gap-4">
                <Form
                    {...WorkHoursController.update.form({ organization })}
                    options={{ preserveScroll: true }}
                >
                    {({ errors, processing }) => (
                        <Card>
                            <CardContent className="space-y-6">
                                <Heading
                                    variant="small"
                                    title="Expected hours"
                                    description="Hours each member is expected to work a week, Monday to Friday. Used for utilization on the Company dashboard."
                                />
                                <div className="grid gap-2">
                                    <Label htmlFor="expected_weekly_hours">
                                        Workspace default (hours a week)
                                    </Label>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <HoursInput
                                            id="expected_weekly_hours"
                                            defaultValue={expectedWeeklyHours}
                                        />
                                        <Button disabled={processing}>
                                            Save
                                        </Button>
                                    </div>
                                    <InputError
                                        message={errors.expected_weekly_hours}
                                    />
                                </div>
                            </CardContent>
                        </Card>
                    )}
                </Form>

                <Card>
                    <CardContent className="space-y-4">
                        <Heading
                            variant="small"
                            title="Per member"
                            description="Override the default for part-time or reduced-hours members."
                        />
                        <ul className="divide-y divide-divider">
                            {members.map((member) => (
                                <MemberRow
                                    key={member.userId}
                                    member={member}
                                    organization={organization}
                                    workspaceDefault={expectedWeeklyHours}
                                />
                            ))}
                        </ul>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
