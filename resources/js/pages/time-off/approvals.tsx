import { Head, usePage } from '@inertiajs/react';
import { CalendarCheck, CircleCheck } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import PageHeader from '@/components/page-header';
import {
    ApproveRequestDialog,
    RejectRequestDialog,
} from '@/components/time-off/time-off-dialogs';
import TimeOffRequestsTable from '@/components/time-off/time-off-requests-table';
import TimeOffTabs from '@/components/time-off/time-off-tabs';
import type { Organization } from '@/types';
import type {
    PtoApprovalRow,
    TimeOffApprovalsPageProps,
} from '@/types/time-off';

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

function SectionHeading({
    title,
    meta,
}: {
    readonly title: string;
    readonly meta: string;
}) {
    return (
        <div className="grid gap-0.5">
            <h2 className="text-base font-semibold text-foreground">{title}</h2>
            <p className="text-sm font-medium text-muted-foreground">{meta}</p>
        </div>
    );
}

export default function TimeOffApprovals({
    timezone,
    approvalsCount,
    toApprove,
    approved,
}: TimeOffApprovalsPageProps) {
    const { t } = useTranslation();
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const organization = organizations.find(
        (candidate) => candidate.id === currentOrganizationId,
    );
    const [approving, setApproving] = useState<PtoApprovalRow | null>(null);
    const [rejecting, setRejecting] = useState<PtoApprovalRow | null>(null);

    if (!organization) {
        return null;
    }

    return (
        <>
            <Head title={t('Time off')} />

            <PageHeader
                title={t('Time off')}
                description={t('Requests from your team.')}
                actions={
                    <TimeOffTabs
                        current="approvals"
                        organization={organization.slug}
                        approvalsCount={approvalsCount}
                    />
                }
            />

            <div className="grid gap-8">
                <section className="grid gap-3">
                    <SectionHeading
                        title={t('To approve')}
                        meta={
                            toApprove === undefined
                                ? t('Loading…')
                                : toApprove.length === 0
                                  ? t('Nothing waiting')
                                  : t('{{count}} requests', {
                                        count: toApprove.length,
                                    })
                        }
                    />
                    <TimeOffRequestsTable
                        variant="to-approve"
                        timezone={timezone}
                        rows={toApprove}
                        empty={{
                            icon: CircleCheck,
                            title: t('Nothing to approve'),
                            body: t(
                                'New requests from your team show up here.',
                            ),
                        }}
                        onApprove={setApproving}
                        onReject={setRejecting}
                    />
                </section>

                <section className="grid gap-3">
                    <SectionHeading
                        title={t('Approved', { context: 'section' })}
                        meta={
                            approved === undefined
                                ? t('Loading…')
                                : approved.length === 0
                                  ? t('Nothing approved yet')
                                  : t('{{count}} requests approved', {
                                        count: approved.length,
                                    })
                        }
                    />
                    <TimeOffRequestsTable
                        variant="approved"
                        timezone={timezone}
                        rows={approved}
                        empty={{
                            icon: CalendarCheck,
                            title: t('No approved time off yet'),
                            body: t('Approved requests are kept here.'),
                        }}
                    />
                </section>
            </div>

            <ApproveRequestDialog
                organization={organization.slug}
                row={approving}
                onClose={() => setApproving(null)}
            />
            <RejectRequestDialog
                organization={organization.slug}
                row={rejecting}
                onClose={() => setRejecting(null)}
            />
        </>
    );
}
