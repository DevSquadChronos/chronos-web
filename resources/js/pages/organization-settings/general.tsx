import { Form, Head } from '@inertiajs/react';
import OrganizationController from '@/actions/App/Http/Controllers/Settings/OrganizationController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Props = {
    readonly organization: {
        name: string;
        slug: string;
    };
};

export default function General({ organization }: Props) {
    return (
        <>
            <Head title="Organization settings" />

            <h1 className="sr-only">Organization settings</h1>

            <Form
                {...OrganizationController.update.form({
                    organization: organization.slug,
                })}
                options={{ preserveScroll: true }}
                className="max-w-3xl space-y-4"
            >
                {({ errors, processing }) => (
                    <>
                        <Card>
                            <CardContent>
                                <div className="space-y-6">
                                    <Heading
                                        variant="small"
                                        title="Organization"
                                        description="Update your organization's name"
                                    />

                                    <div className="grid gap-2">
                                        <Label htmlFor="name">Name</Label>
                                        <Input
                                            id="name"
                                            type="text"
                                            required
                                            minLength={2}
                                            maxLength={60}
                                            name="name"
                                            defaultValue={organization.name}
                                        />
                                        <InputError message={errors.name} />
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        <div className="flex justify-end">
                            <Button disabled={processing}>Save</Button>
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}
