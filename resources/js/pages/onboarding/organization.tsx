import { Form, Head, setLayoutProps, usePage } from '@inertiajs/react';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { store } from '@/routes/onboarding/organization';

export default function OnboardingOrganization() {
    const { can } = usePage().props;

    if (!can.createOrganization) {
        return <OrganizationCreationUnavailable />;
    }

    return (
        <>
            <Head title="Name your organization" />

            <Form
                {...store.form()}
                disableWhileProcessing
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="name">Organization name</Label>
                            <Input
                                id="name"
                                type="text"
                                required
                                minLength={2}
                                maxLength={60}
                                autoFocus
                                name="name"
                                placeholder="Acme Inc"
                            />
                            <InputError message={errors.name} />
                        </div>

                        <Button type="submit" size="lg" display="block">
                            {processing && <Spinner />}
                            Continue
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

function OrganizationCreationUnavailable() {
    setLayoutProps<{ title: string; description: string }>({
        title: 'Organization creation unavailable',
        description: 'You are not part of an organization yet.',
    });

    return (
        <>
            <Head title="Organization creation unavailable" />

            <div className="flex flex-col gap-5">
                <p className="text-sm text-body">
                    Creating organizations is currently unavailable. Ask your
                    organization admin for an invite.
                </p>

                <TextLink href={logout()} className="text-center text-sm">
                    Log out
                </TextLink>
            </div>
        </>
    );
}

OnboardingOrganization.layout = {
    title: 'Name your organization',
    description:
        'Give your organization a name before you get started you can change it later.',
};
