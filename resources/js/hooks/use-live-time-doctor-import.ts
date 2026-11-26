import { useCallback, useMemo, useState } from 'react';
import type {
    TimeDoctorImportLiveProgress,
    TimeDoctorImportProps,
} from '@/types/time-doctor';

type LiveUpdate = {
    readonly source: TimeDoctorImportProps;
    readonly progress: TimeDoctorImportLiveProgress;
};

/**
 * Lays the progress pushed over Reverb on top of the import the server rendered. A pushed update belongs to the props
 * it arrived against, so fresh props from the server replace it.
 */
export function useLiveTimeDoctorImport(
    timeDoctorImport: TimeDoctorImportProps | null,
) {
    const [update, setUpdate] = useState<LiveUpdate | null>(null);

    const current = useMemo(
        () =>
            timeDoctorImport !== null && update?.source === timeDoctorImport
                ? { ...timeDoctorImport, ...update.progress }
                : timeDoctorImport,
        [timeDoctorImport, update],
    );

    const applyProgress = useCallback(
        (progress: TimeDoctorImportLiveProgress) => {
            if (timeDoctorImport !== null) {
                setUpdate({ source: timeDoctorImport, progress });
            }
        },
        [timeDoctorImport],
    );

    return { timeDoctorImport: current, applyProgress };
}
