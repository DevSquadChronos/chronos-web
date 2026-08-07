import { Head, InfiniteScroll } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Table } from '@/components/ui/table';
import type { User } from '@/types';

type Props = {
    readonly users: {
        data: User[];
        next_page_url: string | null;
    };
};

export default function InfiniteScrollPage({ users }: Props) {
    return (
        <>
            <Head title="Infinite Scroll" />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <h1 className="text-2xl font-semibold">Infinite Scroll</h1>
                <p className="text-muted-foreground">
                    Users load automatically as you scroll down.
                </p>
            </div>

            <div className="flex h-full flex-1 flex-col gap-y-2 p-4">
                <Table>
                    <Table.Head>
                        <Table.Row>
                            <Table.HeaderCell>ID</Table.HeaderCell>
                            <Table.HeaderCell>Name</Table.HeaderCell>
                            <Table.HeaderCell>Email</Table.HeaderCell>
                            <Table.HeaderCell>Permissions</Table.HeaderCell>
                            <Table.HeaderCell>Created</Table.HeaderCell>
                        </Table.Row>
                    </Table.Head>
                    <InfiniteScroll
                        data="users"
                        as="tbody"
                        className="bg-white"
                    >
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
                            </Table.Row>
                        ))}
                    </InfiniteScroll>
                </Table>
            </div>
        </>
    );
}
