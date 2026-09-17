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
        <Card className="max-w-3xl border-destructive/40">
            <CardContent>
                <Head title="Danger zone" />

                <h1 className="text-base font-medium text-destructive">
                    Danger zone
                </h1>

                <div className="mt-4">
                    <DeleteOrganization organization={organization} />
                </div>
            </CardContent>
        </Card>
    );
}
