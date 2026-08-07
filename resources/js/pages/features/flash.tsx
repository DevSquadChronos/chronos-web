import { Form, Head } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { show as flashShow } from '@/routes/flash';

export default function FlashPage() {
    return (
        <>
            <Head title="Flash" />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <div>
                    <h1 className="text-2xl font-semibold">
                        Flash Notifications
                    </h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Server-side flash messages shown after a redirect.
                    </p>
                </div>

                <div className="flex flex-wrap gap-3">
                    {(['success', 'error', 'info', 'warning'] as const).map(
                        (type) => (
                            <Form
                                key={type}
                                action={flashShow.url()}
                                method="post"
                            >
                                {({ processing }) => (
                                    <>
                                        <input
                                            type="hidden"
                                            name="type"
                                            value={type}
                                        />
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                            primary={type === 'success'}
                                            error={type === 'error'}
                                            secondary={type === 'warning'}
                                            outline={type === 'info'}
                                            className="capitalize"
                                        >
                                            {type}
                                        </Button>
                                    </>
                                )}
                            </Form>
                        ),
                    )}
                </div>

                <div className="rounded-lg border p-4">
                    <h2 className="mb-2 font-medium">Usage (server-side)</h2>
                    <pre className="bg-muted overflow-x-auto rounded p-3 text-sm">{`Inertia::flash('toast', [
    'type'    => 'success',
    'message' => 'Done!',
]);

return back();`}</pre>
                </div>
            </div>
        </>
    );
}
