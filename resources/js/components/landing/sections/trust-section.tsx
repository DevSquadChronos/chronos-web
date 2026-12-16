import { useTranslation } from 'react-i18next';
import LandingSection, {
    SectionStamp,
} from '@/components/landing/sections/landing-section';

const TRUST_POINTS: ReadonlyArray<{
    readonly id: string;
    readonly titleKey: string;
    readonly descriptionKey: string;
}> = [
    {
        id: 'clock',
        titleKey: 'Trusted server clock',
        descriptionKey:
            "Changing the computer's clock does not change the record.",
    },
    {
        id: 'signed',
        titleKey: 'Signed, tamper-evident data',
        descriptionKey:
            'Desktop entries carry a signature that the server checks.',
    },
    {
        id: 'offline',
        titleKey: 'Offline-first sync',
        descriptionKey:
            'Track without a connection. Entries sync when it returns.',
    },
    {
        id: 'update',
        titleKey: 'Auto-update',
        descriptionKey: 'The desktop app keeps itself current.',
    },
];

const SUSPICIOUS_SIGNALS: ReadonlyArray<{
    readonly id: string;
    readonly labelKey: string;
}> = [
    { id: 'jigglers', labelKey: 'Mouse jigglers' },
    { id: 'commands', labelKey: 'Suspicious commands' },
    { id: 'usb', labelKey: 'USB drives' },
    { id: 'git', labelKey: 'Changed git remotes' },
];

const SAMPLE_ENTRY = {
    task: 'Chronos-142 Checkout retries',
    startedAt: '10:00:00',
    stoppedAt: '10:29:59',
    syncedAt: '10:41:12',
} as const;

/** 16:30, proof: the server clock, signed entries and a sample time entry as a receipt. */
export default function TrustSection() {
    const { t } = useTranslation();

    const receiptRows: ReadonlyArray<{
        readonly id: string;
        readonly label: string;
        readonly value: string;
        readonly verified?: boolean;
    }> = [
        { id: 'task', label: t('Task'), value: SAMPLE_ENTRY.task },
        {
            id: 'started',
            label: t('Started'),
            value: t('{{time}} server clock', {
                time: SAMPLE_ENTRY.startedAt,
            }),
        },
        {
            id: 'stopped',
            label: t('Stopped'),
            value: t('{{time}} server clock', {
                time: SAMPLE_ENTRY.stoppedAt,
            }),
        },
        {
            id: 'source',
            label: t('Source', { context: 'entry' }),
            value: t('Chronos for macOS'),
        },
        {
            id: 'recorded',
            label: t('Recorded'),
            value: t('offline, synced {{time}}', {
                time: SAMPLE_ENTRY.syncedAt,
            }),
        },
        {
            id: 'signature',
            label: t('Signature'),
            value: t('verified'),
            verified: true,
        },
    ];

    return (
        <LandingSection
            id="trust"
            headingId="trust-h"
            className="lp-trust bg-(--lp-trust-bg) text-(--lp-obj-ink)"
        >
            <div className="lp-wrap grid grid-cols-1 items-start gap-[clamp(28px,5vw,72px)] min-[961px]:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
                <div>
                    <SectionStamp id="trust" />
                    <h2 id="trust-h">
                        {t('Hours that hold up when someone asks.')}
                    </h2>
                    <p className="lp-lede mt-5">
                        {t(
                            'Time is stamped by your Chronos server, not the laptop. What the desktop app records is signed, so edits after the fact show up.',
                        )}
                    </p>
                    <ul className="mt-8 flex flex-col">
                        {TRUST_POINTS.map((point) => (
                            <li
                                key={point.id}
                                className="flex flex-col gap-1 border-t border-(--lp-obj-line) py-4"
                            >
                                <b className="text-[17px]">
                                    {t(point.titleKey)}
                                </b>
                                <span className="text-[15px] text-(--lp-obj-ink-2)">
                                    {t(point.descriptionKey)}
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
                <figure
                    className="m-0 min-w-0 overflow-x-auto rounded-[22px] border border-(--lp-obj-line) bg-[rgba(241,235,248,.05)] p-[clamp(16px,2.4vw,28px)] font-mono text-[13.5px]"
                    aria-label={t('Illustration of a recorded time entry')}
                >
                    <div className="mb-1.5 flex flex-wrap justify-between gap-3 border-b border-dashed border-(--lp-obj-line) pb-3.5 font-sans">
                        <b className="text-base">{t('Time entry')}</b>
                        <span className="text-sm text-(--lp-obj-ink-2)">
                            {t('Example')}
                        </span>
                    </div>
                    <dl className="m-0 grid grid-cols-[max-content_minmax(0,1fr)]">
                        {receiptRows.map((row) => (
                            <div key={row.id} className="contents">
                                <dt className="m-0 border-b border-dashed border-(--lp-obj-line) py-[9px] pr-[22px] text-(--lp-obj-ink-2)">
                                    {row.label}
                                </dt>
                                <dd
                                    className={
                                        row.verified
                                            ? 'm-0 border-b border-dashed border-(--lp-obj-line) py-[9px] wrap-anywhere text-[#a77be0]'
                                            : 'm-0 border-b border-dashed border-(--lp-obj-line) py-[9px] wrap-anywhere'
                                    }
                                >
                                    {row.value}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    <div className="mt-[22px] font-sans">
                        <p className="mb-2.5 text-sm text-(--lp-obj-ink-2)">
                            {t('Suspicious activity detection looks for:')}
                        </p>
                        <ul className="flex flex-wrap gap-1.5">
                            {SUSPICIOUS_SIGNALS.map((signal) => (
                                <li
                                    key={signal.id}
                                    className="rounded-md bg-[rgba(241,235,248,.1)] px-2.5 py-1 text-[13px] font-semibold text-(--lp-obj-ink)"
                                >
                                    {t(signal.labelKey)}
                                </li>
                            ))}
                        </ul>
                    </div>
                </figure>
            </div>
        </LandingSection>
    );
}
