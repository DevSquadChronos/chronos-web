import { router } from '@inertiajs/react';
import { useConnectionStatus, useEcho } from '@laravel/echo-react';
import { useEffect, useRef } from 'react';
import type {
    TimeDoctorImportLiveProgress,
    TimeDoctorImportProps,
} from '@/types/time-doctor';

const reloadProps = { only: ['timeDoctor', 'timeDoctorImport'] };

type Props = {
    readonly organizationId: number;
    readonly timeDoctorImport: TimeDoctorImportProps | null;
    readonly onProgress: (progress: TimeDoctorImportLiveProgress) => void;
};

/**
 * Listens to the organization's Reverb channel and keeps the import card live instead of polling the server. Renders
 * nothing, and only runs in the browser: connecting to Reverb is not something the server render should do.
 *
 * Progress events only carry the live numbers, so the page is reloaded whenever the import starts or ends (the skipped
 * and failed lists come from the server) and when the socket connects, to catch up with what it missed.
 */
export default function TimeDoctorImportLive({
    organizationId,
    timeDoctorImport,
    onProgress,
}: Props) {
    const connectionStatus = useConnectionStatus();
    const importActive = timeDoctorImport?.state === 'running';
    const processedJobs = timeDoctorImport?.processedJobs ?? 0;

    // `useEcho` leaves and re-joins the channel whenever its dependencies change, and an event that arrives while it
    // re-joins is lost. The listener reads the latest state through a ref so its dependencies never change.
    const latest = useRef({ importActive, processedJobs, onProgress });

    useEffect(() => {
        latest.current = { importActive, processedJobs, onProgress };
    });

    useEcho<TimeDoctorImportLiveProgress>(
        `organizations.${organizationId}.time-doctor.progress`,
        '.time-doctor.import.progressed',
        (progress) => {
            const current = latest.current;

            if (!current.importActive || progress.state !== 'running') {
                router.reload(reloadProps);

                return;
            }

            // Queued broadcasts can arrive out of order; the job count never goes back.
            if (progress.processedJobs >= current.processedJobs) {
                current.onProgress(progress);
            }
        },
        [organizationId],
    );

    useEffect(() => {
        if (connectionStatus === 'connected' && importActive) {
            router.reload(reloadProps);
        }
    }, [connectionStatus, importActive]);

    return null;
}
