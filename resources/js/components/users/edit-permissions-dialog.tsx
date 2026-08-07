import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { updatePermissions } from '@/actions/App/Http/Controllers/Admin/UsersController';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import type { Permission, User } from '@/types';

interface Props {
    readonly user: User;
    readonly allPermissions: Permission[];
    readonly open: boolean;
    readonly onClose: () => void;
}

export function EditPermissionsDialog({
    user,
    allPermissions,
    open,
    onClose,
}: Props) {
    const { data, setData, processing, put } = useForm({
        permissions: (user.permissions ?? []).map((p) => p.id),
    });

    function toggle(id: number) {
        setData(
            'permissions',
            data.permissions.includes(id)
                ? data.permissions.filter((p) => p !== id)
                : [...data.permissions, id],
        );
    }

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        put(updatePermissions(user).url, { onSuccess: onClose });
    }

    return (
        <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
            <Dialog.Content>
                <Dialog.Header>
                    <Dialog.Title>Permissions — {user.name}</Dialog.Title>
                </Dialog.Header>
                <form onSubmit={handleSubmit} className="space-y-4">
                    <div className="space-y-2">
                        {allPermissions.map((perm) => (
                            <div
                                key={perm.id}
                                className="flex items-center gap-2"
                            >
                                <Checkbox
                                    id={`perm-${perm.id}`}
                                    checked={data.permissions.includes(perm.id)}
                                    onChange={() => toggle(perm.id)}
                                />
                                <Label
                                    htmlFor={`perm-${perm.id}`}
                                    className="cursor-pointer font-normal"
                                >
                                    {perm.name}
                                </Label>
                            </div>
                        ))}
                        {allPermissions.length === 0 && (
                            <p className="text-muted-foreground text-sm">
                                No permissions configured.
                            </p>
                        )}
                    </div>
                    <Dialog.Footer>
                        <Button type="button" outline onClick={onClose}>
                            Cancel
                        </Button>
                        <Button type="submit" primary disabled={processing}>
                            {processing ? 'Saving…' : 'Save'}
                        </Button>
                    </Dialog.Footer>
                </form>
            </Dialog.Content>
        </Dialog>
    );
}
