import { Head, router, usePage } from '@inertiajs/react';
import { MoreVertical } from 'lucide-react';
import { useState } from 'react';
import {
    index as usersIndex,
    impersonate,
} from '@/actions/App/Http/Controllers/Admin/UsersController';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table } from '@/components/ui/table';
import type { SortDir, SortState } from '@/components/ui/table';
import { EditPermissionsDialog } from '@/components/users/edit-permissions-dialog';
import { EditUserDialog } from '@/components/users/edit-user-dialog';
import { dashboard as adminDashboard } from '@/routes/admin';
import type { Paginator, Permission, User } from '@/types';

type Filters = {
    search?: string;
    sort_by?: string;
    sort_dir?: SortDir;
};

type Props = {
    readonly users: Paginator<User>;
    readonly permissions: Permission[];
    readonly filters: Filters;
};

export default function AdminUsersIndex({
    users,
    permissions,
    filters,
}: Props) {
    const { auth } = usePage().props;
    const [searchFilter, setSearchFilter] = useState(filters.search ?? '');
    const [editingUser, setEditingUser] = useState<User | null>(null);
    const [permissionsUser, setPermissionsUser] = useState<User | null>(null);

    const currentSort: SortState = {
        key: filters.sort_by ?? 'id',
        dir: filters.sort_dir ?? 'desc',
    };

    function getParams(overrides: Record<string, string> = {}) {
        return {
            search: searchFilter,
            sort_by: currentSort.key,
            sort_dir: currentSort.dir,
            ...overrides,
        };
    }

    function search(value = searchFilter) {
        router.get(usersIndex().url, getParams({ search: value }), {
            preserveState: true,
            replace: true,
        });
    }

    function handleSort(key: string) {
        const dir =
            currentSort.key === key && currentSort.dir === 'asc'
                ? 'desc'
                : 'asc';
        router.get(
            usersIndex().url,
            getParams({ sort_by: key, sort_dir: dir }),
            { preserveState: true, replace: true },
        );
    }

    function handleKeyDown(e: React.KeyboardEvent) {
        if (e.key === 'Enter') {
            search();
        }
    }

    function handleImpersonate(user: User) {
        router.post(impersonate(user).url);
    }

    return (
        <>
            <Head title="Users" />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex h-fit w-full flex-wrap items-center gap-4 rounded-sm py-4">
                    <div className="flex w-full flex-col justify-between gap-3 md:flex-row">
                        <div className="flex items-center gap-x-2">
                            <h1 className="text-2xl font-semibold">Users</h1>
                        </div>

                        <div className="flex flex-col justify-end space-y-4 gap-x-2 md:ml-auto md:flex-row md:space-y-0">
                            <Input
                                placeholder="Search by name or email…"
                                value={searchFilter}
                                onChange={(e) =>
                                    setSearchFilter(e.target.value)
                                }
                                onKeyDown={handleKeyDown}
                                className="max-w-xs"
                            />
                            <Button onClick={() => search()} outline>
                                Search
                            </Button>
                            {filters.search && (
                                <Button
                                    ghost
                                    onClick={() => {
                                        setSearchFilter('');
                                        router.get(
                                            usersIndex().url,
                                            {},
                                            {
                                                preserveState: true,
                                                replace: true,
                                            },
                                        );
                                    }}
                                >
                                    Clear
                                </Button>
                            )}
                        </div>
                    </div>
                </div>

                <Table>
                    <Table.Head>
                        <Table.Row>
                            <Table.HeaderCell
                                sortKey="id"
                                currentSort={currentSort}
                                onSort={handleSort}
                            >
                                ID
                            </Table.HeaderCell>
                            <Table.HeaderCell
                                sortKey="name"
                                currentSort={currentSort}
                                onSort={handleSort}
                            >
                                Name
                            </Table.HeaderCell>
                            <Table.HeaderCell
                                sortKey="email"
                                currentSort={currentSort}
                                onSort={handleSort}
                            >
                                Email
                            </Table.HeaderCell>
                            <Table.HeaderCell>Permissions</Table.HeaderCell>
                            <Table.HeaderCell
                                sortKey="created_at"
                                currentSort={currentSort}
                                onSort={handleSort}
                            >
                                Created
                            </Table.HeaderCell>
                            <Table.HeaderCell className="w-20 text-center">
                                Actions
                            </Table.HeaderCell>
                        </Table.Row>
                    </Table.Head>
                    <Table.Body>
                        {users.data.map((user) => (
                            <Table.Row key={user.id}>
                                <Table.Cell className="text-gray-400">
                                    {user.id}
                                </Table.Cell>
                                <Table.Cell>{user.name}</Table.Cell>
                                <Table.Cell>{user.email}</Table.Cell>
                                <Table.Cell>
                                    <div className="flex flex-wrap gap-1">
                                        {(user.permissions ?? []).length ===
                                        0 ? (
                                            <span className="text-gray-400">
                                                —
                                            </span>
                                        ) : (
                                            (user.permissions ?? []).map(
                                                (p) => (
                                                    <Badge
                                                        key={p.id}
                                                        variant="secondary"
                                                    >
                                                        {p.name}
                                                    </Badge>
                                                ),
                                            )
                                        )}
                                    </div>
                                </Table.Cell>
                                <Table.Cell className="text-gray-400">
                                    {new Date(
                                        user.created_at,
                                    ).toLocaleDateString()}
                                </Table.Cell>
                                <Table.Cell className="text-center">
                                    <DropdownMenu>
                                        <DropdownMenuTrigger asChild>
                                            <button className="cursor-pointer p-1 text-gray-400 transition-colors hover:text-gray-700">
                                                <MoreVertical className="size-4" />
                                            </button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end">
                                            <DropdownMenuItem
                                                onClick={() =>
                                                    setEditingUser(user)
                                                }
                                            >
                                                Edit
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                onClick={() =>
                                                    setPermissionsUser(user)
                                                }
                                            >
                                                Permissions
                                            </DropdownMenuItem>
                                            {auth.user.id !== user.id &&
                                                user.email_verified_at && (
                                                    <DropdownMenuItem
                                                        onClick={() =>
                                                            handleImpersonate(
                                                                user,
                                                            )
                                                        }
                                                    >
                                                        Impersonate
                                                    </DropdownMenuItem>
                                                )}
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </Table.Cell>
                            </Table.Row>
                        ))}
                        {users.data.length === 0 && (
                            <Table.Row>
                                <Table.Cell
                                    colSpan={6}
                                    className="h-14 text-center text-gray-400"
                                >
                                    No users found.
                                </Table.Cell>
                            </Table.Row>
                        )}
                    </Table.Body>
                </Table>

                <Pagination paginator={users} />
            </div>

            {editingUser && (
                <EditUserDialog
                    key={editingUser.id}
                    user={editingUser}
                    open={true}
                    onClose={() => setEditingUser(null)}
                />
            )}

            {permissionsUser && (
                <EditPermissionsDialog
                    key={`perms-${permissionsUser.id}`}
                    user={permissionsUser}
                    allPermissions={permissions}
                    open={true}
                    onClose={() => setPermissionsUser(null)}
                />
            )}
        </>
    );
}

AdminUsersIndex.layout = {
    breadcrumbs: [
        { title: 'Admin', href: adminDashboard() },
        { title: 'Users', href: usersIndex().url },
    ],
};
