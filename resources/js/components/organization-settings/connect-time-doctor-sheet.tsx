import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { SubmitEvent } from 'react';
import { useTranslation } from 'react-i18next';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Sheet,
    SheetBody,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { company, connect } from '@/routes/integrations/time-doctor';

export type TimeDoctorCompanyOption = {
    readonly id: string;
    readonly name: string;
};

type Props = {
    readonly open: boolean;
    readonly onOpenChange: (open: boolean) => void;
    readonly organization: { slug: string };
    readonly companies: readonly TimeDoctorCompanyOption[] | null;
    readonly onConnected: () => void;
};

export default function ConnectTimeDoctorSheet({
    open,
    onOpenChange,
    organization,
    companies,
    onConnected,
}: Props) {
    const { t } = useTranslation();
    const [useDifferentAccount, setUseDifferentAccount] = useState(false);
    const credentials = useForm({ email: '', password: '' });
    const pick = useForm({ company_id: '' });
    const pickingCompany =
        companies !== null && companies.length > 0 && !useDifferentAccount;
    const processing = credentials.processing || pick.processing;

    function handleOpenChange(nextOpen: boolean) {
        if (processing) {
            return;
        }

        if (!nextOpen) {
            credentials.reset();
            credentials.clearErrors();
            pick.reset();
            pick.clearErrors();
            setUseDifferentAccount(false);
        }

        onOpenChange(nextOpen);
    }

    function submitCredentials(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();
        pick.clearErrors();

        credentials.post(connect.url({ organization: organization.slug }), {
            preserveScroll: true,
            onSuccess: (page) => {
                setUseDifferentAccount(false);

                if (page.props.timeDoctorCompanies === null) {
                    onConnected();
                }
            },
            onFinish: () => credentials.reset('password'),
        });
    }

    function submitCompany(event: SubmitEvent<HTMLFormElement>) {
        event.preventDefault();

        pick.post(company.url({ organization: organization.slug }), {
            preserveScroll: true,
            onSuccess: onConnected,
        });
    }

    return (
        <Sheet open={open} onOpenChange={handleOpenChange}>
            <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-md">
                <SheetHeader className="p-6">
                    <SheetTitle>{t('Connect Time Doctor')}</SheetTitle>
                    <SheetDescription>
                        {pickingCompany
                            ? t(
                                  'This account manages more than one company. Choose the one to connect.',
                              )
                            : t(
                                  'Sign in with a Time Doctor owner or admin account. Chronos only reads data and stores the credentials until an import finishes.',
                              )}
                    </SheetDescription>
                </SheetHeader>

                {pickingCompany ? (
                    <form
                        noValidate
                        onSubmit={submitCompany}
                        className="flex min-h-0 flex-1 flex-col"
                    >
                        <SheetBody>
                            <div className="grid gap-2">
                                <Label htmlFor="connect-time-doctor-company">
                                    {t('Company')}
                                    <span aria-hidden>*</span>
                                </Label>
                                <Select
                                    value={pick.data.company_id}
                                    onValueChange={(value) =>
                                        pick.setData('company_id', value)
                                    }
                                >
                                    <SelectTrigger
                                        id="connect-time-doctor-company"
                                        className="w-full"
                                        aria-invalid={!!pick.errors.company_id}
                                    >
                                        <SelectValue
                                            placeholder={t('Select a company…')}
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {companies.map((option) => (
                                            <SelectItem
                                                key={option.id}
                                                value={option.id}
                                            >
                                                {option.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={pick.errors.company_id} />
                            </div>
                        </SheetBody>

                        <SheetFooter>
                            <Button
                                type="button"
                                variant="outline-neutral"
                                disabled={processing}
                                onClick={() => {
                                    pick.clearErrors();
                                    setUseDifferentAccount(true);
                                }}
                            >
                                {t('Use a different account')}
                            </Button>
                            <Button
                                type="submit"
                                disabled={processing || !pick.data.company_id}
                            >
                                {processing && <Spinner />}
                                {processing ? t('Connecting…') : t('Connect')}
                            </Button>
                        </SheetFooter>
                    </form>
                ) : (
                    <form
                        onSubmit={submitCredentials}
                        className="flex min-h-0 flex-1 flex-col"
                    >
                        <SheetBody>
                            <div className="grid gap-4">
                                <InputError message={pick.errors.company_id} />
                                <div className="grid gap-2">
                                    <Label htmlFor="connect-time-doctor-email">
                                        {t('Time Doctor email')}
                                        <span aria-hidden>*</span>
                                    </Label>
                                    <Input
                                        id="connect-time-doctor-email"
                                        type="email"
                                        required
                                        autoFocus
                                        autoComplete="off"
                                        value={credentials.data.email}
                                        onChange={(event) =>
                                            credentials.setData(
                                                'email',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={
                                            !!credentials.errors.email
                                        }
                                    />
                                    <InputError
                                        message={credentials.errors.email}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="connect-time-doctor-password">
                                        {t('Time Doctor password')}
                                        <span aria-hidden>*</span>
                                    </Label>
                                    <Input
                                        id="connect-time-doctor-password"
                                        type="password"
                                        required
                                        autoComplete="new-password"
                                        value={credentials.data.password}
                                        onChange={(event) =>
                                            credentials.setData(
                                                'password',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={
                                            !!credentials.errors.password
                                        }
                                    />
                                    <InputError
                                        message={credentials.errors.password}
                                    />
                                </div>
                            </div>
                        </SheetBody>

                        <SheetFooter>
                            <Button
                                type="button"
                                variant="outline-neutral"
                                disabled={processing}
                                onClick={() => handleOpenChange(false)}
                            >
                                {t('Cancel')}
                            </Button>
                            <Button type="submit" disabled={processing}>
                                {processing && <Spinner />}
                                {processing ? t('Connecting…') : t('Continue')}
                            </Button>
                        </SheetFooter>
                    </form>
                )}
            </SheetContent>
        </Sheet>
    );
}
