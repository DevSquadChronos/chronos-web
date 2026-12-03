import { Head } from '@inertiajs/react';
import DeleteUser from '@/components/delete-user';
import type { OwnershipTransfer } from '@/components/delete-user';
import { Card, CardContent } from '@/components/ui/card';
import { dangerZone } from '@/routes/profile';

export default function DangerZone({
    hasPassword,
    ownershipTransfers,
}: {
    readonly hasPassword: boolean;
    readonly ownershipTransfers: ReadonlyArray<OwnershipTransfer>;
}) {
    return (
        <Card className="max-w-3xl border-danger-200 dark:border-danger-600">
            <CardContent>
                <Head title="Danger zone" />

                <h2 className="text-base font-medium text-danger-600 dark:text-danger-300">
                    Danger zone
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

DangerZone.layout = {
    breadcrumbs: [
        {
            title: 'Danger zone',
            href: dangerZone(),
        },
    ],
};
