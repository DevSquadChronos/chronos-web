import { useForm } from '@inertiajs/react';
import { ImageUp, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import type { ChangeEvent } from 'react';
import { useTranslation } from 'react-i18next';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import UserAvatar from '@/components/user-avatar';
import { destroy, update } from '@/routes/profile/avatar';

const MAX_BYTES = 5 * 1024 * 1024;
const OUTPUT_SIDE = 512;
const ACCEPTED_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

type Props = {
    readonly user: { readonly name: string; readonly avatar?: string | null };
    readonly hasUploadedAvatar: boolean;
};

/**
 * Keeps the centered square of the picked image, scaled down to at most
 * OUTPUT_SIDE pixels. Only the first frame of an animated image is kept.
 */
async function cropToCenteredSquare(file: File): Promise<File> {
    const bitmap = await createImageBitmap(file);
    const side = Math.min(bitmap.width, bitmap.height);
    const outputSide = Math.min(side, OUTPUT_SIDE);
    const canvas = document.createElement('canvas');

    canvas.width = outputSide;
    canvas.height = outputSide;

    const context = canvas.getContext('2d');

    if (context === null) {
        bitmap.close();

        throw new Error('Canvas is not available.');
    }

    context.drawImage(
        bitmap,
        (bitmap.width - side) / 2,
        (bitmap.height - side) / 2,
        side,
        side,
        0,
        0,
        outputSide,
        outputSide,
    );
    bitmap.close();

    const blob = await new Promise<Blob | null>((resolve) => {
        canvas.toBlob(resolve, 'image/webp', 0.9);
    });

    if (blob === null) {
        throw new Error('The image could not be encoded.');
    }

    // Some browsers cannot encode WEBP and return a PNG, so name the file by its real type.
    return new File([blob], `avatar.${blob.type.split('/')[1]}`, {
        type: blob.type,
    });
}

export default function ProfileAvatar({ user, hasUploadedAvatar }: Props) {
    const { t } = useTranslation();
    const fileInput = useRef<HTMLInputElement>(null);
    const [pickError, setPickError] = useState<string | null>(null);
    const [cropping, setCropping] = useState(false);
    const [confirmOpen, setConfirmOpen] = useState(false);
    const upload = useForm<{ avatar: File | null }>({ avatar: null });
    const removal = useForm({});

    async function handleFileChange(event: ChangeEvent<HTMLInputElement>) {
        const file = event.target.files?.[0];

        event.target.value = '';
        setPickError(null);
        upload.clearErrors();

        if (file === undefined) {
            return;
        }

        if (!ACCEPTED_TYPES.includes(file.type)) {
            setPickError(t('Choose a JPG, PNG or WEBP image.'));

            return;
        }

        if (file.size > MAX_BYTES) {
            setPickError(t('The image must be 5 MB or smaller.'));

            return;
        }

        setCropping(true);

        try {
            const cropped = await cropToCenteredSquare(file);

            upload.transform(() => ({ avatar: cropped }));
            upload.post(update.url(), { preserveScroll: true });
        } catch {
            setPickError(t("This file isn't a readable image."));
        } finally {
            setCropping(false);
        }
    }

    function handleRemove() {
        removal.delete(destroy.url(), {
            preserveScroll: true,
            onSuccess: () => {
                setConfirmOpen(false);
                setPickError(null);
                upload.clearErrors();
            },
        });
    }

    const busy = cropping || upload.processing;

    return (
        <Card>
            <CardContent>
                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title={t('Profile icon')}
                        description={t(
                            'Shown next to your name across the app. JPG, PNG or WEBP, up to 5 MB.',
                        )}
                    />

                    <div className="flex flex-wrap items-center gap-4">
                        <UserAvatar
                            user={user}
                            className="size-20 text-2xl"
                            fallbackClassName="text-2xl"
                        />

                        <input
                            ref={fileInput}
                            type="file"
                            accept={ACCEPTED_TYPES.join(',')}
                            className="sr-only"
                            tabIndex={-1}
                            aria-label={t('Choose a profile icon')}
                            data-test="profile-avatar-input"
                            onChange={handleFileChange}
                        />

                        <Button
                            type="button"
                            variant="outline-neutral"
                            disabled={busy}
                            data-test="profile-avatar-upload-button"
                            onClick={() => fileInput.current?.click()}
                        >
                            {busy ? <Spinner /> : <ImageUp />}
                            {hasUploadedAvatar
                                ? t('Change icon')
                                : t('Upload icon')}
                        </Button>

                        {hasUploadedAvatar && (
                            <AlertDialog
                                open={confirmOpen}
                                onOpenChange={setConfirmOpen}
                            >
                                <AlertDialogTrigger asChild>
                                    <Button
                                        type="button"
                                        variant="outline-neutral"
                                        data-test="profile-avatar-remove-button"
                                    >
                                        <Trash2 />
                                        {t('Remove')}
                                    </Button>
                                </AlertDialogTrigger>

                                <AlertDialogContent>
                                    <AlertDialogHeader>
                                        <AlertDialogTitle>
                                            {t('Remove your profile icon?')}
                                        </AlertDialogTitle>
                                        <AlertDialogDescription>
                                            {t(
                                                'Your icon is replaced by your Google photo if you have one, otherwise by your initials.',
                                            )}
                                        </AlertDialogDescription>
                                    </AlertDialogHeader>

                                    <AlertDialogFooter>
                                        <AlertDialogCancel>
                                            {t('Cancel')}
                                        </AlertDialogCancel>
                                        <AlertDialogAction
                                            variant="danger"
                                            disabled={removal.processing}
                                            data-test="confirm-remove-avatar-button"
                                            onClick={(event) => {
                                                event.preventDefault();
                                                handleRemove();
                                            }}
                                        >
                                            {removal.processing && <Spinner />}
                                            {t('Remove icon')}
                                        </AlertDialogAction>
                                    </AlertDialogFooter>
                                </AlertDialogContent>
                            </AlertDialog>
                        )}
                    </div>

                    <InputError message={pickError ?? upload.errors.avatar} />
                </div>
            </CardContent>
        </Card>
    );
}
