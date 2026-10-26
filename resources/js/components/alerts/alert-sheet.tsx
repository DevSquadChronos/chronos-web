import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import type { AlertEditor } from '@/types/alerts';

type Props = {
    readonly editor: AlertEditor;
    readonly onClose: () => void;
};

export default function AlertSheet({ editor, onClose }: Props) {
    const isEditing = editor.mode === 'edit';

    return (
        <Sheet
            open
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-[480px]">
                <SheetHeader className="p-6">
                    <SheetTitle>
                        {isEditing ? 'Edit alert' : 'New alert'}
                    </SheetTitle>
                    <SheetDescription>
                        {isEditing
                            ? 'Changes apply to the next notification sent.'
                            : 'Remind people with a message of your own when something on their time needs attention.'}
                    </SheetDescription>
                </SheetHeader>
            </SheetContent>
        </Sheet>
    );
}
