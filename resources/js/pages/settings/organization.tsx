import { Form, Head, usePage } from '@inertiajs/react';
import OrganizationController from '@/actions/App/Http/Controllers/Settings/OrganizationController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import DeleteOrganization from '@/components/settings/delete-organization';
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

type PageProps = {
    can: {
        organization: {
            deleteOrganization: boolean;
        };
    };
};

export default function Organization({ organization }: Props) {
    const { can } = usePage<PageProps>().props;

    return (
        <Card>
            <CardContent>
                <Head title="Organization settings" />

                <h1 className="sr-only">Organization settings</h1>

                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title="Organization"
                        description="Update your organization's name"
                    />

                    <Form
                        {...OrganizationController.update.form({
                            organization: organization.slug,
                        })}
                        options={{ preserveScroll: true }}
                        className="space-y-6"
                    >
                        {({ errors, processing }) => (
                            <>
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

                                <Button disabled={processing}>Save</Button>
                            </>
                        )}
                    </Form>
                </div>

                {can.organization.deleteOrganization && (
                    <div className="mt-6">
                        <DeleteOrganization organization={organization} />
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
