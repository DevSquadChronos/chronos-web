import { Form, Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import WorkHoursController from '@/actions/App/Http/Controllers/Settings/WorkHoursController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import UserAvatar from '@/components/user-avatar';
import { useFormat } from '@/lib/format';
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
    const { t } = useTranslation();
    const { number } = useFormat();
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
                            ? t('orgSettings.workHours.workspaceDefault', {
                                  hours: number(workspaceDefault),
                              })
                            : t('orgSettings.workHours.hoursPerWeek', {
                                  hours: number(member.expectedWeeklyHours),
                              })}
                    </p>
                </div>
            </div>

            <Form
                key={member.expectedWeeklyHours ?? 'default'}
                {...WorkHoursController.updateMember.form(args)}
                options={{ preserveScroll: true }}
                className="flex flex-wrap items-start gap-2"
            >
                {({ errors, processing }) => (
                    <>
                        <div className="flex flex-col gap-1">
                            <Label
                                htmlFor={`hours-${member.userId}`}
                                className="sr-only"
                            >
                                {t('orgSettings.workHours.memberHoursLabel', {
                                    name: member.name,
                                })}
                            </Label>
                            <HoursInput
                                id={`hours-${member.userId}`}
                                defaultValue={
                                    member.expectedWeeklyHours ?? undefined
                                }
                                placeholder={number(workspaceDefault)}
                            />
                            <InputError
                                message={errors.expected_weekly_hours}
                            />
                        </div>
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={processing}
                        >
                            {t('common.save')}{' '}
                        </Button>
                        {member.expectedWeeklyHours === null ? null : (
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                onClick={() =>
                                    router.visit(
                                        WorkHoursController.destroyMember(args),
                                        {
                                            preserveScroll: true,
                                        },
                                    )
                                }
                            >
                                {t('orgSettings.workHours.useDefault')}
                            </Button>
                        )}
                    </>
                )}
            </Form>
        </li>
    );
}

export default function WorkHours() {
    const { t } = useTranslation();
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
            <Head title={t('orgSettings.workHours.title')} />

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
                                    title={t(
                                        'orgSettings.workHours.expectedHours',
                                    )}
                                    description={t(
                                        'orgSettings.workHours.expectedHoursDescription',
                                    )}
                                />
                                <div className="flex flex-wrap items-end gap-3">
                                    <div className="grid gap-2">
                                        <Label htmlFor="expected_weekly_hours">
                                            {t(
                                                'orgSettings.workHours.workspaceDefaultLabel',
                                            )}
                                        </Label>
                                        <HoursInput
                                            id="expected_weekly_hours"
                                            defaultValue={expectedWeeklyHours}
                                        />
                                    </div>
                                    <Button disabled={processing}>
                                        {t('common.save')}
                                    </Button>
                                </div>
                                <InputError
                                    message={errors.expected_weekly_hours}
                                />
                            </CardContent>
                        </Card>
                    )}
                </Form>

                <Card>
                    <CardContent className="space-y-4">
                        <Heading
                            variant="small"
                            title={t('orgSettings.workHours.perMember')}
                            description={t(
                                'orgSettings.workHours.perMemberDescription',
                            )}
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
