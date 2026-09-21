import { Form } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useRef } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';

type Props = {
    readonly hasPassword: boolean;
};

export default function DeleteUser({ hasPassword }: Props) {
    const passwordInput = useRef<HTMLInputElement>(null);

    return (
        <div className="flex h-[100px] shrink-0 items-center justify-between gap-4 self-stretch">
            <div className="space-y-0.5">
                <p className="text-sm font-medium">Delete your account</p>
                <p className="text-sm text-slate-600 dark:text-slate-300">
                    Permanently deletes your account, profile information, and
                    access to every organization you belong to. This can&apos;t
                    be undone.
                </p>
            </div>

            <Dialog>
                <DialogTrigger asChild>
                    <Button variant="danger" data-test="delete-user-button">
                        <Trash2 />
                        Delete account
                    </Button>
                </DialogTrigger>

                <DialogContent>
                    <DialogTitle>
                        Are you sure you want to delete your account?
                    </DialogTitle>

                    <DialogDescription>
                        {hasPassword
                            ? 'Once your account is deleted, all of its resources and data will also be permanently deleted. Please enter your password to confirm you would like to permanently delete your account.'
                            : 'Once your account is deleted, all of its resources and data will also be permanently deleted.'}
                    </DialogDescription>

                    <Form
                        {...ProfileController.destroy.form()}
                        options={{ preserveScroll: true }}
                        onError={() => passwordInput.current?.focus()}
                        resetOnSuccess
                        className="space-y-6 pt-4"
                    >
                        {({ resetAndClearErrors, processing, errors }) => (
                            <>
                                {hasPassword && (
                                    <div className="grid gap-2">
                                        <Label
                                            htmlFor="password"
                                            className="sr-only"
                                        >
                                            Password
                                        </Label>
                                        <PasswordInput
                                            id="password"
                                            name="password"
                                            ref={passwordInput}
                                            placeholder="Password"
                                            autoComplete="current-password"
                                        />
                                        <InputError message={errors.password} />
                                    </div>
                                )}

                                <DialogFooter className="gap-2">
                                    <DialogClose asChild>
                                        <Button
                                            variant="ghost"
                                            onClick={() =>
                                                resetAndClearErrors()
                                            }
                                        >
                                            Cancel
                                        </Button>
                                    </DialogClose>

                                    <Button
                                        type="submit"
                                        variant="danger"
                                        disabled={processing}
                                        data-test="confirm-delete-user-button"
                                    >
                                        Delete account
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>
        </div>
    );
}
