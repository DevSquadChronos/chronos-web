import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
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
} from '@/components/ui/alert-dialog';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useTimeOffLabels } from '@/hooks/use-time-off-labels';
import {
    approve as approveRoute,
    cancel as cancelRoute,
    decline as declineRoute,
} from '@/routes/timeOff';
import type { PtoApprovalRow, PtoRequestRow } from '@/types/time-off';

type DialogProps<Row> = {
    readonly organization: string;
    readonly row: Row | null;
    readonly onClose: () => void;
};

const REASON_MAX_LENGTH = 500;

/**
 * The row a dialog last opened with, so its text stays put while it animates closed, and a
 * close handler that gives focus back to the button that opened it, or to its card or section
 * when the action removed that button.
 */
function useShownRow<Row>(row: Row | null): {
    shown: Row | null;
    returnFocus: (event: Event) => void;
} {
    const [shown, setShown] = useState(row);
    const [focusTargets, setFocusTargets] = useState<{
        opener: HTMLElement;
        section: HTMLElement | null;
    } | null>(null);

    if (row !== null && row !== shown) {
        const opener =
            document.activeElement instanceof HTMLElement
                ? document.activeElement
                : null;

        setShown(row);
        setFocusTargets(
            opener === null
                ? null
                : {
                      opener,
                      section: opener.closest<HTMLElement>(
                          '[data-slot="card"], section',
                      ),
                  },
        );
    }

    const returnFocus = (event: Event) => {
        if (focusTargets === null) {
            return;
        }

        const { opener, section } = focusTargets;

        if (opener.isConnected) {
            event.preventDefault();
            opener.focus();

            return;
        }

        if (section?.isConnected) {
            event.preventDefault();
            section.setAttribute('tabindex', '-1');
            section.focus();
        }
    };

    return { shown: row ?? shown, returnFocus };
}

export function WithdrawRequestDialog({
    organization,
    row,
    onClose,
}: DialogProps<PtoRequestRow>) {
    const { t } = useTranslation();
    const labels = useTimeOffLabels();
    const { shown, returnFocus } = useShownRow(row);
    const { submit, processing } = useForm();

    const withdraw = () => {
        if (row === null) {
            return;
        }

        submit('post', cancelRoute.url({ organization, ptoRequest: row.id }), {
            preserveScroll: true,
            onError: (errors) =>
                toast.error(
                    errors.request ?? t('The request could not be withdrawn.'),
                ),
            onFinish: onClose,
        });
    };

    return (
        <AlertDialog
            open={row !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <AlertDialogContent onCloseAutoFocus={returnFocus}>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {shown
                            ? t('Withdraw your request for {{period}}?', {
                                  period: labels.period(shown),
                              })
                            : ''}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {shown
                            ? t(
                                  '{{length}} · {{hours}}. Your approvers won’t see it anymore. You can send a new request later.',
                                  {
                                      length: labels.length(shown),
                                      hours: labels.hours(
                                          shown.expectedSeconds,
                                      ),
                                  },
                              )
                            : ''}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>{t('Keep request')}</AlertDialogCancel>
                    <AlertDialogAction
                        variant="danger"
                        disabled={processing}
                        onClick={(event) => {
                            event.preventDefault();
                            withdraw();
                        }}
                    >
                        {processing && <Spinner />}
                        {t('Withdraw request')}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}

export function ApproveRequestDialog({
    organization,
    row,
    onClose,
}: DialogProps<PtoApprovalRow>) {
    const { t } = useTranslation();
    const labels = useTimeOffLabels();
    const { shown, returnFocus } = useShownRow(row);
    const { submit, processing } = useForm();

    const approve = () => {
        if (row === null) {
            return;
        }

        submit('post', approveRoute.url({ organization, ptoRequest: row.id }), {
            preserveScroll: true,
            onError: (errors) =>
                toast.error(
                    errors.request ?? t('The request could not be updated.'),
                ),
            onFinish: onClose,
        });
    };

    return (
        <AlertDialog
            open={row !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <AlertDialogContent onCloseAutoFocus={returnFocus}>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {shown
                            ? t('Approve {{name}}’s time off?', {
                                  name: shown.requester.name,
                              })
                            : ''}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {shown
                            ? t(
                                  '{{period}} · {{length}} · {{hours}}. The days are booked and come off their balance.',
                                  {
                                      period: labels.period(shown),
                                      length: labels.length(shown),
                                      hours: labels.hours(
                                          shown.expectedSeconds,
                                      ),
                                  },
                              )
                            : ''}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>{t('Cancel')}</AlertDialogCancel>
                    <AlertDialogAction
                        disabled={processing}
                        onClick={(event) => {
                            event.preventDefault();
                            approve();
                        }}
                    >
                        {processing && <Spinner />}
                        {t('Approve request')}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}

export function RejectRequestDialog({
    organization,
    row,
    onClose,
}: DialogProps<PtoApprovalRow>) {
    const { t } = useTranslation();
    const labels = useTimeOffLabels();
    const { shown, returnFocus } = useShownRow(row);
    const { data, setData, post, processing, errors, reset, clearErrors } =
        useForm<{ reason: string }>({ reason: '' });

    const close = () => {
        reset();
        clearErrors();
        onClose();
    };

    const reject = () => {
        if (row === null) {
            return;
        }

        post(declineRoute.url({ organization, ptoRequest: row.id }), {
            preserveScroll: true,
            onSuccess: close,
            onError: (formErrors) => {
                if (formErrors.request !== undefined) {
                    toast.error(formErrors.request);
                    close();
                }
            },
        });
    };

    return (
        <AlertDialog
            open={row !== null}
            onOpenChange={(open) => !open && close()}
        >
            <AlertDialogContent onCloseAutoFocus={returnFocus}>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {shown
                            ? t('Reject {{name}}’s time off?', {
                                  name: shown.requester.name,
                              })
                            : ''}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {shown
                            ? t(
                                  '{{period}} · {{length}}. They can send a new request.',
                                  {
                                      period: labels.period(shown),
                                      length: labels.length(shown),
                                  },
                              )
                            : ''}
                    </AlertDialogDescription>
                </AlertDialogHeader>

                <div className="grid gap-2">
                    <Label htmlFor="time-off-reject-reason">
                        {t('Reason')}
                    </Label>
                    <Textarea
                        id="time-off-reject-reason"
                        rows={3}
                        maxLength={REASON_MAX_LENGTH}
                        value={data.reason}
                        placeholder={t('e.g. Sprint review that morning')}
                        onChange={(event) =>
                            setData('reason', event.target.value)
                        }
                    />
                    <p className="text-xs text-muted-foreground">
                        {t(
                            'Optional. If you add one, they see it with the decision.',
                        )}
                    </p>
                    <InputError message={errors.reason} />
                </div>

                <AlertDialogFooter>
                    <AlertDialogCancel>{t('Cancel')}</AlertDialogCancel>
                    <AlertDialogAction
                        variant="danger"
                        disabled={processing}
                        onClick={(event) => {
                            event.preventDefault();
                            reject();
                        }}
                    >
                        {processing && <Spinner />}
                        {t('Reject request')}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
