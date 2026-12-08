import { Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import DeleteUser from '@/components/delete-user';
import type { OwnershipTransfer } from '@/components/delete-user';
import { Card, CardContent } from '@/components/ui/card';

export default function DangerZone({
    hasPassword,
    ownershipTransfers,
}: {
    readonly hasPassword: boolean;
    readonly ownershipTransfers: ReadonlyArray<OwnershipTransfer>;
}) {
    const { t } = useTranslation();

    return (
        <Card className="max-w-3xl border-danger-200 dark:border-danger-600">
            <CardContent>
                <Head title={t('Danger zone')} />

                <h2 className="text-base font-medium text-danger-600 dark:text-danger-300">
                    {t('Danger zone')}
                </h2>

                <div className="mt-4">
                    <DeleteUser
                        hasPassword={hasPassword}
                        ownershipTransfers={ownershipTransfers}
                    />
                </div>
            </CardContent>
        </Card>
    );
}
