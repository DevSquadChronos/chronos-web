import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/onboarding/organization';

export default function OnboardingOrganization() {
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
                                variant="brand"
                                type="text"
                                required
                                minLength={2}
                                maxLength={60}
                                autoFocus
                                name="name"
                                placeholder="Acme Inc"
                            />
                            <InputError variant="brand" message={errors.name} />
                        </div>

                        <Button type="submit" variant="brand" display="block">
                            {processing && <Spinner />}
                            Continue
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

OnboardingOrganization.layout = {
    title: 'Name your organization',
    description:
        'Give your organization a name before you get started you can change it later.',
};
