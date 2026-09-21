import { Head } from '@inertiajs/react';
import DeleteOrganization from '@/components/organization-settings/delete-organization';
import { Card, CardContent } from '@/components/ui/card';

type Props = {
    readonly organization: {
        name: string;
        slug: string;
    };
};

export default function DangerZone({ organization }: Props) {
    return (
        <Card className="max-w-3xl border-danger-200 dark:border-danger-600">
            <CardContent>
                <Head title="Danger zone" />

                <h1 className="text-base font-medium text-danger-600 dark:text-danger-300">
                    Danger zone
                </h1>

                <div className="mt-4">
                    <DeleteOrganization organization={organization} />
                </div>
            </CardContent>
        </Card>
    );
}
