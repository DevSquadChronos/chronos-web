import { Head } from '@inertiajs/react';
import { Card, CardContent } from '@/components/ui/card';
import { Switch } from '@/components/ui/switch';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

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
        <>
            <Head title="Role permissions" />

            <div>
                <h1 className="text-2xl font-bold">Role permissions</h1>
                <p className="mt-2 text-muted-foreground">
                    See what each role can do in your organization
                </p>
            </div>

            <Card>
                <CardContent>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Permission</TableHead>
                                {roles.map((role) => (
                                    <TableHead
                                        key={role.value}
                                        className="text-center"
                                    >
                                        {role.label}
                                    </TableHead>
                                ))}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {permissions.map((permission) => (
                                <TableRow key={permission.key}>
                                    <TableCell>
                                        <div className="font-medium">
                                            {permission.label}
                                        </div>
                                        <div className="text-muted-foreground">
                                            {permission.description}
                                        </div>
                                    </TableCell>
                                    {roles.map((role) => (
                                        <TableCell
                                            key={role.value}
                                            className="text-center"
                                        >
                                            <Switch
                                                checked={
                                                    role.permissions[
                                                        permission.key
                                                    ]
                                                }
                                                disabled
                                            />
                                        </TableCell>
                                    ))}
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>

                    <p className="mt-6 text-sm text-muted-foreground">
                        Owners always have every permission.
                    </p>
                </CardContent>
            </Card>
        </>
    );
}
