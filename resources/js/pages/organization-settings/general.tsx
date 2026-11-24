import { Form, Head, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import OrganizationController from '@/actions/App/Http/Controllers/Settings/OrganizationController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { update as updateTwoFactor } from '@/routes/organization/twoFactor';

type Props = {
    readonly organization: {
        name: string;
        slug: string;
        requireTwoFactor: boolean;
    };
};

export default function General({ organization }: Props) {
    const { t } = useTranslation();
    const twoFactorForm = useForm({
        require_two_factor: organization.requireTwoFactor,
    });

    return (
        <>
            <Head title={t('orgSettings.general.pageTitle')} />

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
                                        title={t(
                                            'orgSettings.general.sectionTitle',
                                        )}
                                        description={t(
                                            'orgSettings.general.sectionDescription',
                                        )}
                                    />

                                    <div className="grid gap-2">
                                        <Label htmlFor="name">
                                            {t('common.name')}
                                        </Label>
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
                            <Button disabled={processing}>
                                {t('common.save')}
                            </Button>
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
                                title={t('orgSettings.general.securityTitle')}
                                description={t(
                                    'orgSettings.general.securityDescription',
                                )}
                            />

                            <div className="flex items-start justify-between gap-4">
                                <div className="space-y-0.5">
                                    <Label htmlFor="require_two_factor">
                                        {t(
                                            'orgSettings.general.requireTwoFactor',
                                        )}
                                    </Label>
                                    <p className="text-sm text-muted-foreground">
                                        {t(
                                            'orgSettings.general.requireTwoFactorHelp',
                                        )}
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
                        {t('common.save')}{' '}
                    </Button>
                </div>
            </form>
        </>
    );
}
