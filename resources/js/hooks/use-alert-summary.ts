import { useHttp } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { summary as summaryRoute } from '@/routes/alerts';
import type { AlertDraft, AlertSummary } from '@/types/alerts';

const DEBOUNCE_MS = 250;

type SummaryPayload = Omit<AlertDraft, 'name' | 'message'>;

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
