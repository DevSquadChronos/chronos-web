import { Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Card, CardContent } from '@/components/ui/card';

type Permission = {
    key: string;
    label: string;
    description: string;
};

type Role = {
    value: string;
    label: string;
    permissions: Record<string, boolean>;
};

type Props = {
    readonly permissions: Permission[];
    readonly roles: Role[];
};

export default function Roles({ permissions, roles }: Props) {
    return (
        <Card>
            <CardContent>
                <Head title="Roles" />

                <h1 className="sr-only">Roles</h1>

                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title="Roles"
                        description="See which permissions each role has"
                    />

                    <pre className="sr-only">
                        {JSON.stringify({ permissions, roles })}
                    </pre>
                </div>
            </CardContent>
        </Card>
    );
}
