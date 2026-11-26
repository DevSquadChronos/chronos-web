import { Form, Head, useForm, usePage } from '@inertiajs/react';
import OrganizationController from '@/actions/App/Http/Controllers/Settings/OrganizationController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { update as updateOrganizationCreation } from '@/routes/organization/organizationCreation';
import { update as updateTwoFactor } from '@/routes/organization/twoFactor';

type Props = {
    readonly organization: {
        name: string;
        slug: string;
        requireTwoFactor: boolean;
    };
    readonly canManageOrganizationCreation: boolean;
};

export default function General({
    organization,
    canManageOrganizationCreation,
}: Props) {
    const { can } = usePage().props;
    const twoFactorForm = useForm({
        require_two_factor: organization.requireTwoFactor,
    });

    return (
        <>
            <Head title="Organization settings" />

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

            <form
                className="mt-4 max-w-3xl space-y-4"
                onSubmit={(event) => {
                    event.preventDefault();

                    twoFactorForm.put(
                        updateTwoFactor.url({
                            organization: organization.slug,
                        }),
                        { preserveScroll: true },
                    );
                }}
            >
                <Card>
                    <CardContent>
                        <div className="space-y-6">
                            <Heading
                                variant="small"
                                title="Security"
                                description="Control how members sign in to this organization"
                            />

                            <div className="flex items-start justify-between gap-4">
                                <div className="space-y-0.5">
                                    <Label htmlFor="require_two_factor">
                                        Require two-factor authentication
                                    </Label>
                                    <p className="text-sm text-muted-foreground">
                                        Members without two-factor
                                        authentication are asked to set it up at
                                        their next login before they can access
                                        the organization. Turning this off does
                                        not remove two-factor authentication
                                        from accounts that already use it.
                                    </p>
                                </div>
                                <Switch
                                    id="require_two_factor"
                                    checked={
                                        twoFactorForm.data.require_two_factor
                                    }
                                    onCheckedChange={(checked) =>
                                        twoFactorForm.setData(
                                            'require_two_factor',
                                            checked,
                                        )
                                    }
                                />
                            </div>

                            <InputError
                                message={
                                    twoFactorForm.errors.require_two_factor
                                }
                            />
                        </div>
                    </CardContent>
                </Card>

                <div className="flex justify-end">
                    <Button
                        disabled={twoFactorForm.processing}
                        data-test="update-two-factor-requirement-button"
                    >
                        Save
                    </Button>
                </div>
            </form>

            {canManageOrganizationCreation && (
                <OrganizationCreationForm
                    organizationSlug={organization.slug}
                    enabled={can.createOrganization}
                />
            )}
        </>
    );
}

function OrganizationCreationForm({
    organizationSlug,
    enabled,
}: {
    readonly organizationSlug: string;
    readonly enabled: boolean;
}) {
    const form = useForm({
        allow_organization_creation: enabled,
    });

    return (
        <form
            className="mt-4 max-w-3xl space-y-4"
            onSubmit={(event) => {
                event.preventDefault();

                form.put(
                    updateOrganizationCreation.url({
                        organization: organizationSlug,
                    }),
                    { preserveScroll: true },
                );
            }}
        >
            <Card>
                <CardContent>
                    <div className="space-y-6">
                        <Heading
                            variant="small"
                            title="Organization creation"
                            description="Control whether new organizations can be created on the platform"
                        />

                        <div className="flex items-start justify-between gap-4">
                            <div className="space-y-0.5">
                                <Label htmlFor="allow_organization_creation">
                                    Allow organization creation
                                </Label>
                                <p className="text-sm text-muted-foreground">
                                    When off, nobody can create a new
                                    organization. Existing organizations and
                                    their members are not affected.
                                </p>
                            </div>
                            <Switch
                                id="allow_organization_creation"
                                checked={form.data.allow_organization_creation}
                                onCheckedChange={(checked) =>
                                    form.setData(
                                        'allow_organization_creation',
                                        checked,
                                    )
                                }
                            />
                        </div>

                        <InputError
                            message={form.errors.allow_organization_creation}
                        />
                    </div>
                </CardContent>
            </Card>

            <div className="flex justify-end">
                <Button
                    disabled={form.processing}
                    data-test="update-organization-creation-button"
                >
                    Save
                </Button>
            </div>
        </form>
    );
}
