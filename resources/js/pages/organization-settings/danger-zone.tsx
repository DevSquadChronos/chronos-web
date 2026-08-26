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
        <Card className="max-w-3xl">
            <CardContent>
                <Head title="Danger zone" />

                <h1 className="sr-only">Danger zone</h1>

                <DeleteOrganization organization={organization} />
            </CardContent>
        </Card>
    );
}
