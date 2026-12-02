import { Head, useForm, usePage } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { update as updateFeatures } from '@/routes/features';
import type { Organization } from '@/types';

type Props = {
    readonly features: {
        productManagerReportingLine: boolean;
    };
};

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

export default function Features({ features }: Props) {
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;
    const currentOrganization = organizations.find(
        (organization) => organization.id === currentOrganizationId,
    );

    const form = useForm({
        product_manager_reporting_line: features.productManagerReportingLine,
    });

    if (!currentOrganization) {
        return null;
    }

    return (
        <>
            <Head title="Feature settings" />

            <form
                className="max-w-3xl space-y-4"
                onSubmit={(event) => {
                    event.preventDefault();

                    form.put(
                        updateFeatures.url({
                            organization: currentOrganization.slug,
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
                                title="Features"
                                description="Turn optional features on or off for this organization"
                            />

                            <div className="flex items-start justify-between gap-4">
                                <div className="space-y-0.5">
                                    <Label htmlFor="product_manager_reporting_line">
                                        Product Manager reporting line
                                    </Label>
                                    <p className="text-sm text-muted-foreground">
                                        Lets admins set who each Product Manager
                                        reports to from the member page. When
                                        off, the reporting line is hidden and no
                                        reporting relationships are shown.
                                    </p>
                                </div>
                                <Switch
                                    id="product_manager_reporting_line"
                                    checked={
                                        form.data.product_manager_reporting_line
                                    }
                                    onCheckedChange={(checked) =>
                                        form.setData(
                                            'product_manager_reporting_line',
                                            checked,
                                        )
                                    }
                                />
                            </div>

                            <InputError
                                message={
                                    form.errors.product_manager_reporting_line
                                }
                            />
                        </div>
                    </CardContent>
                </Card>

                <div className="flex justify-end">
                    <Button
                        disabled={form.processing}
                        data-test="update-features-button"
                    >
                        Save
                    </Button>
                </div>
            </form>
        </>
    );
}
