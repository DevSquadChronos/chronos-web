import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { update } from '@/actions/App/Http/Controllers/Admin/UsersController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { User } from '@/types';

interface Props {
    readonly user: User;
    readonly open: boolean;
    readonly onClose: () => void;
}

export function EditUserDialog({ user, open, onClose }: Props) {
    const { data, setData, errors, processing, patch, reset } = useForm({
        name: user.name,
        email: user.email,
    });

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        patch(update(user).url, { onSuccess: onClose });
    }

    function handleClose() {
        reset();
        onClose();
    }

    return (
        <Dialog open={open} onOpenChange={(o) => !o && handleClose()}>
            <Dialog.Content>
                <Dialog.Header>
                    <Dialog.Title>Edit User</Dialog.Title>
                </Dialog.Header>
                <form onSubmit={handleSubmit} className="space-y-4">
                    <div className="space-y-1">
                        <Label htmlFor="edit-name">Name</Label>
                        <Input
                            id="edit-name"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                        />
                        <InputError message={errors.name} />
                    </div>
                    <div className="space-y-1">
                        <Label htmlFor="edit-email">Email</Label>
                        <Input
                            id="edit-email"
                            type="email"
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                        />
                        <InputError message={errors.email} />
                    </div>
                    <Dialog.Footer>
                        <Button type="button" outline onClick={handleClose}>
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
