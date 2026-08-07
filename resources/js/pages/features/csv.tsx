import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';

export default function CsvPage() {
    return (
        <>
            <Head title="CSV Import" />
            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <div>
                    <h1 className="text-2xl font-semibold">CSV Import</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Upload a CSV file to queue an import job.
                    </p>
                </div>

                <div className="max-w-md rounded-lg border p-6">
                    <Form
                        action="/csv"
                        method="post"
                        encType="multipart/form-data"
                    >
                        {({ errors, processing, wasSuccessful, reset }) => (
                            <div className="space-y-4">
                                <div className="space-y-1">
                                    <label
                                        htmlFor="csv-file"
                                        className="text-sm font-medium"
                                    >
                                        CSV File
                                    </label>
                                    <input
                                        id="csv-file"
                                        name="file"
                                        type="file"
                                        accept=".csv,text/csv"
                                        className="border-input bg-background block w-full cursor-pointer rounded-md border px-3 py-2 text-sm file:mr-3 file:border-0 file:bg-transparent file:text-sm file:font-medium"
                                    />
                                    <InputError message={errors.file} />
                                </div>

                                <div className="flex gap-2">
                                    <Button
                                        type="submit"
                                        primary
                                        disabled={processing}
                                    >
                                        {processing ? 'Uploading…' : 'Import'}
                                    </Button>
                                    <Button
                                        type="button"
                                        outline
                                        onClick={() => reset()}
                                    >
                                        Cancel
                                    </Button>
                                </div>

                                {wasSuccessful && (
                                    <p className="text-sm text-green-600">
                                        Import queued successfully.
                                    </p>
                                )}
                            </div>
                        )}
                    </Form>
                </div>
            </div>
        </>
    );
}
