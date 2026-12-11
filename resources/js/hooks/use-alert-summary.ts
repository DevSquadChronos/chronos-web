import { useHttp } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { summary as summaryRoute } from '@/routes/alerts';
import type { AlertDraft, AlertSummary } from '@/types/alerts';

const DEBOUNCE_MS = 250;

type SummaryPayload = Omit<
    AlertDraft,
    'name' | 'message' | 'name_translations' | 'message_translations'
>;

/** The name, message and their translations don't change the summary, so typing them sends nothing. */
function summaryPayload(draft: AlertDraft): SummaryPayload {
    return {
        type: draft.type,
        every_hours: draft.every_hours,
        thresholds: draft.thresholds,
        idle_percent: draft.idle_percent,
        idle_after_hours: draft.idle_after_hours,
        project_ids: draft.project_ids,
        audience: draft.audience,
        role_ids: draft.role_ids,
        member_ids: draft.member_ids,
        recipients: draft.recipients,
    };
}

/**
 * Keeps the alert sheet's summary and reach in step with the draft. The server works them out with the
 * same code as the alerts list, so the sheet always shows what the list will show after saving.
 */
export function useAlertSummary(
    organization: string,
    draft: AlertDraft,
    initialSummary: AlertSummary,
): AlertSummary {
    const [summary, setSummary] = useState(initialSummary);
    const payload = summaryPayload(draft);
    const payloadKey = JSON.stringify(payload);
    const requestedKey = useRef(payloadKey);
    const http = useHttp<SummaryPayload, AlertSummary>(payload);
    const httpRef = useRef(http);

    useEffect(() => {
        httpRef.current = http;
    });

    useEffect(() => {
        if (payloadKey === requestedKey.current) {
            return;
        }

        const timer = setTimeout(() => {
            requestedKey.current = payloadKey;

            const request = httpRef.current;
            request.cancel();
            request.transform(() => JSON.parse(payloadKey) as SummaryPayload);
            // Failures keep the last summary on screen; Inertia reports them through its own events.
            request
                .post(summaryRoute.url({ organization }), {
                    onSuccess: (response) => setSummary(response),
                })
                .catch(() => undefined);
        }, DEBOUNCE_MS);

        return () => clearTimeout(timer);
    }, [organization, payloadKey]);

    return summary;
}
