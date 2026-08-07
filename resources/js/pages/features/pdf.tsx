import { Head } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Table } from '@/components/ui/table';

type User = { id: number; name: string; email: string; created_at: string };

type Props = { readonly users: User[] };

function download() {
    globalThis.location.href = '/pdf/download';
}

export default function PdfPage({ users }: Props) {
    return (
        <>
            <Head title="PDF Export" />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex items-center justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold">PDF Export</h1>
                    </div>
                    <Button outline onClick={download}>
                        <Download className="mr-2 size-4" />
                        Download PDF
                    </Button>
                </div>

                <Table>
                    <Table.Head>
                        <Table.Row>
                            <Table.HeaderCell>ID</Table.HeaderCell>
                            <Table.HeaderCell>Name</Table.HeaderCell>
                            <Table.HeaderCell>Email</Table.HeaderCell>
                            <Table.HeaderCell>Joined</Table.HeaderCell>
                        </Table.Row>
                    </Table.Head>
                    <Table.Body>
                        {users.map((u) => (
                            <Table.Row key={u.id}>
                                <Table.Cell className="text-gray-400">
                                    {u.id}
                                </Table.Cell>
                                <Table.Cell>{u.name}</Table.Cell>
                                <Table.Cell>{u.email}</Table.Cell>
                                <Table.Cell className="text-gray-400">
                                    {new Date(
                                        u.created_at,
                                    ).toLocaleDateString()}
                                </Table.Cell>
                            </Table.Row>
                        ))}
                        {users.length === 0 && (
                            <Table.Row>
                                <Table.Cell
                                    colSpan={4}
                                    className="h-14 text-center text-gray-400"
                                >
                                    No users found.
                                </Table.Cell>
                            </Table.Row>
                        )}
                    </Table.Body>
                </Table>
            </div>
        </>
    );
}
