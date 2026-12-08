import { Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import DeleteOrganization from '@/components/organization-settings/delete-organization';
import TransferOwnership from '@/components/organization-settings/transfer-ownership';
import type { TransferCandidate } from '@/components/organization-settings/transfer-ownership';
import { Card, CardContent } from '@/components/ui/card';
import { Separator } from '@/components/ui/separator';

type Props = {
    readonly organization: {
        name: string;
        slug: string;
    };
    readonly transferCandidates: ReadonlyArray<TransferCandidate>;
    readonly hasPassword: boolean;
};

export default function DangerZone({
    organization,
    transferCandidates,
    hasPassword,
}: Props) {
    const { t } = useTranslation();

    return (
        <Card className="max-w-3xl border-danger-200 dark:border-danger-600">
            <CardContent>
                <Head title={t('Danger zone')} />

                <h2 className="text-base font-medium text-danger-600 dark:text-danger-300">
                    {t('Danger zone')}
                </h2>

                <div className="mt-4">
                    <TransferOwnership
                        organization={organization}
                        candidates={transferCandidates}
                        hasPassword={hasPassword}
                    />
                </div>

                <Separator className="my-4" />

                <DeleteOrganization organization={organization} />
            </CardContent>
        </Card>
    );
}
