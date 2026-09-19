import { Head } from '@inertiajs/react';
import DeleteUser from '@/components/delete-user';
import { Card, CardContent } from '@/components/ui/card';
import { dangerZone } from '@/routes/profile';

export default function DangerZone({
    hasPassword,
}: {
    readonly hasPassword: boolean;
}) {
    return (
        <Card className="max-w-3xl border-danger-200 dark:border-danger-600">
            <CardContent>
                <Head title="Danger zone" />

                <h1 className="text-base font-medium text-danger-600 dark:text-danger-300">
                    Danger zone
                </h1>

                <div className="mt-4">
                    <DeleteUser hasPassword={hasPassword} />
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
