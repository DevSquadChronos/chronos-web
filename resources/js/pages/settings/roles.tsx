import { Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Card, CardContent } from '@/components/ui/card';
import { Switch } from '@/components/ui/switch';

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
                <Head title="Role permissions" />

                <h1 className="sr-only">Role permissions</h1>

                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title="Role permissions"
                        description="See what each role can do in your organization"
                    />

                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b">
                                    <th className="py-2 text-left font-medium text-muted-foreground">
                                        Permission
                                    </th>
                                    {roles.map((role) => (
                                        <th
                                            key={role.value}
                                            className="px-4 py-2 text-center font-medium text-muted-foreground"
                                        >
                                            {role.label}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {permissions.map((permission) => (
                                    <tr
                                        key={permission.key}
                                        className="border-b last:border-0"
                                    >
                                        <td className="py-3 pr-4">
                                            <div className="font-medium">
                                                {permission.label}
                                            </div>
                                            <div className="text-muted-foreground">
                                                {permission.description}
                                            </div>
                                        </td>
                                        {roles.map((role) => (
                                            <td
                                                key={role.value}
                                                className="px-4 py-3 text-center"
                                            >
                                                <Switch
                                                    checked={
                                                        role.permissions[
                                                            permission.key
                                                        ]
                                                    }
                                                    disabled
                                                />
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    <p className="text-sm text-muted-foreground">
                        Owners always have every permission.
                    </p>
                </div>
            </CardContent>
        </Card>
    );
}
