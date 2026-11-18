import { Form, router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { confirm as confirmPassword, confirmation } from '@/routes/password';
import {
    confirm,
    disable,
    enable,
    qrCode,
    recoveryCodes,
    regenerateRecoveryCodes,
    secretKey,
} from '@/routes/two-factor';

type Props = {
    readonly enabled: boolean;
    readonly pending: boolean;
    readonly requiredByOrganization: boolean;
    readonly passwordConfirmationRequired: boolean;
};

type SetupData = {
    readonly svg: string;
    readonly secretKey: string;
};

async function getJson<T>(url: string): Promise<T> {
    const response = await fetch(url, {
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });

    if (!response.ok) {
        throw new Error(`Request failed with status ${response.status}`);
    }

    return (await response.json()) as T;
}

export default function TwoFactorSetupCard({
    enabled,
    pending,
    requiredByOrganization,
    passwordConfirmationRequired,
}: Props) {
    const [setupData, setSetupData] = useState<SetupData | null>(null);
    const [codes, setCodes] = useState<readonly string[] | null>(null);
    const [loadFailed, setLoadFailed] = useState(false);
    const [working, setWorking] = useState(false);
    const [copied, setCopied] = useState(false);
    const codeInput = useRef<HTMLInputElement>(null);

    const ensurePasswordConfirmed = useCallback(async () => {
        if (!passwordConfirmationRequired) {
            return true;
        }

        try {
            const { confirmed } = await getJson<{ confirmed: boolean }>(
                confirmation.url(),
            );

            if (!confirmed) {
                router.visit(confirmPassword.url());
            }

            return confirmed;
        } catch {
            setLoadFailed(true);

            return false;
        }
    }, [passwordConfirmationRequired]);

    const loadSetupData = useCallback(async () => {
        if (!(await ensurePasswordConfirmed())) {
            return;
        }

        try {
            const [qr, key] = await Promise.all([
                getJson<{ svg: string }>(qrCode.url()),
                getJson<{ secretKey: string }>(secretKey.url()),
            ]);

            setSetupData({ svg: qr.svg, secretKey: key.secretKey });
            setLoadFailed(false);
        } catch {
            setLoadFailed(true);
        }
    }, [ensurePasswordConfirmed]);

    const loadRecoveryCodes = useCallback(async () => {
        if (!(await ensurePasswordConfirmed())) {
            return;
        }

        try {
            setCodes(await getJson<string[]>(recoveryCodes.url()));
            setLoadFailed(false);
        } catch {
            setLoadFailed(true);
        }
    }, [ensurePasswordConfirmed]);

    useEffect(() => {
        if (pending) {
            // eslint-disable-next-line react-hooks/set-state-in-effect
            void loadSetupData();
        } else {
            setSetupData(null);
        }
    }, [pending, loadSetupData]);

    async function post(url: string, onSuccess?: () => void) {
        setWorking(true);

        if (!(await ensurePasswordConfirmed())) {
            setWorking(false);

            return;
        }

        router.post(
            url,
            {},
            {
                preserveScroll: true,
                onSuccess,
                onFinish: () => setWorking(false),
            },
        );
    }

    async function disableTwoFactor() {
        if (!(await ensurePasswordConfirmed())) {
            return;
        }

        setCodes(null);
        router.delete(disable.url(), { preserveScroll: true });
    }

    function copyCodes() {
        if (!codes) {
            return;
        }

        void globalThis.navigator.clipboard
            .writeText(codes.join('\n'))
            .then(() => setCopied(true));
    }

    function downloadCodes() {
        if (!codes) {
            return;
        }

        const contents = [
            'Chronos two-factor authentication recovery codes',
            'Each code can be used once to log in if you lose your authenticator app. Keep this file somewhere safe.',
            '',
            ...codes,
            '',
        ].join('\n');

        const url = URL.createObjectURL(
            new Blob([contents], { type: 'text/plain' }),
        );
        const link = globalThis.document.createElement('a');

        link.href = url;
        link.download = 'chronos-recovery-codes.txt';
        link.click();

        URL.revokeObjectURL(url);
    }

    return (
        <Card>
            <CardContent>
                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title="Two-factor authentication"
                        description="Add a second step at login with a code from an authenticator app"
                    />

                    {!enabled && !pending && (
                        <div className="space-y-4">
                            <p className="text-sm text-muted-foreground">
                                {requiredByOrganization
                                    ? 'An organization you belong to requires two-factor authentication. Set it up to keep using it.'
                                    : 'When enabled, you will be asked for a code from your authenticator app each time you log in.'}
                            </p>
                            <Button
                                type="button"
                                disabled={working}
                                data-test="enable-two-factor-button"
                                onClick={() => {
                                    void post(enable.url());
                                }}
                            >
                                {working && <Spinner />}
                                Enable two-factor authentication
                            </Button>
                        </div>
                    )}

                    {pending && (
                        <div className="space-y-4">
                            <p className="text-sm text-muted-foreground">
                                Scan this QR code with your authenticator app,
                                or enter the setup key by hand. Then type the
                                6-digit code the app shows to finish.
                            </p>

                            {setupData ? (
                                <div className="space-y-3">
                                    <img
                                        alt="Two-factor authentication QR code"
                                        className="size-48 rounded-md bg-white p-2"
                                        src={`data:image/svg+xml;utf8,${encodeURIComponent(setupData.svg)}`}
                                    />
                                    <p className="text-sm">
                                        <span className="text-muted-foreground">
                                            Setup key:{' '}
                                        </span>
                                        <code className="font-mono break-all">
                                            {setupData.secretKey}
                                        </code>
                                    </p>
                                </div>
                            ) : (
                                !loadFailed && <Spinner />
                            )}

                            <Form
                                {...confirm.form()}
                                errorBag="confirmTwoFactorAuthentication"
                                options={{ preserveScroll: true }}
                                resetOnError
                                onError={() => codeInput.current?.focus()}
                                onSuccess={() => {
                                    void loadRecoveryCodes();
                                }}
                                className="space-y-3"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <div className="grid max-w-xs gap-2">
                                            <Label htmlFor="two-factor-code">
                                                Authentication code
                                            </Label>
                                            <Input
                                                id="two-factor-code"
                                                ref={codeInput}
                                                name="code"
                                                inputMode="numeric"
                                                autoComplete="one-time-code"
                                                maxLength={6}
                                                placeholder="123456"
                                            />
                                            <InputError message={errors.code} />
                                        </div>
                                        <Button
                                            disabled={processing}
                                            data-test="confirm-two-factor-button"
                                        >
                                            {processing && <Spinner />}
                                            Confirm
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </div>
                    )}

                    {enabled && (
                        <div className="space-y-4">
                            <p className="text-sm text-muted-foreground">
                                Two-factor authentication is on. Keep your
                                recovery codes somewhere safe: each one can be
                                used once to log in if you lose your
                                authenticator app.
                            </p>

                            {codes && (
                                <div className="space-y-3">
                                    <ul className="grid max-w-xs gap-1 rounded-md bg-muted p-3 font-mono text-sm">
                                        {codes.map((code) => (
                                            <li key={code}>{code}</li>
                                        ))}
                                    </ul>
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            type="button"
                                            variant="outline-neutral"
                                            onClick={copyCodes}
                                        >
                                            {copied ? 'Copied' : 'Copy codes'}
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline-neutral"
                                            data-test="download-recovery-codes-button"
                                            onClick={downloadCodes}
                                        >
                                            Download codes
                                        </Button>
                                    </div>
                                </div>
                            )}

                            <div className="flex flex-wrap gap-2">
                                {!codes && (
                                    <Button
                                        type="button"
                                        variant="outline-neutral"
                                        data-test="show-recovery-codes-button"
                                        onClick={() => {
                                            void loadRecoveryCodes();
                                        }}
                                    >
                                        Show recovery codes
                                    </Button>
                                )}
                                <Button
                                    type="button"
                                    variant="outline-neutral"
                                    disabled={working}
                                    data-test="regenerate-recovery-codes-button"
                                    onClick={() => {
                                        setCopied(false);
                                        void post(
                                            regenerateRecoveryCodes.url(),
                                            () => {
                                                void loadRecoveryCodes();
                                            },
                                        );
                                    }}
                                >
                                    Regenerate recovery codes
                                </Button>

                                <AlertDialog>
                                    <AlertDialogTrigger asChild>
                                        <Button
                                            type="button"
                                            variant="danger"
                                            data-test="disable-two-factor-button"
                                        >
                                            Disable
                                        </Button>
                                    </AlertDialogTrigger>
                                    <AlertDialogContent>
                                        <AlertDialogHeader>
                                            <AlertDialogTitle>
                                                Disable two-factor
                                                authentication?
                                            </AlertDialogTitle>
                                            <AlertDialogDescription>
                                                {requiredByOrganization
                                                    ? 'An organization you belong to requires two-factor authentication, so you will be asked to set it up again before you can use it.'
                                                    : 'You will no longer be asked for a code when you log in.'}
                                            </AlertDialogDescription>
                                        </AlertDialogHeader>
                                        <AlertDialogFooter>
                                            <AlertDialogCancel>
                                                Cancel
                                            </AlertDialogCancel>
                                            <AlertDialogAction
                                                variant="danger"
                                                data-test="confirm-disable-two-factor-button"
                                                onClick={() => {
                                                    void disableTwoFactor();
                                                }}
                                            >
                                                Disable
                                            </AlertDialogAction>
                                        </AlertDialogFooter>
                                    </AlertDialogContent>
                                </AlertDialog>
                            </div>
                        </div>
                    )}

                    {loadFailed && (
                        <InputError message="Something went wrong. Please reload the page and try again." />
                    )}
                </div>
            </CardContent>
        </Card>
    );
}
