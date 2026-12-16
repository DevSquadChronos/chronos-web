import { useTranslation } from 'react-i18next';
import type { TeamTagTone } from '@/components/landing/sections/team-parts';
import { TeamPanel, TeamTag } from '@/components/landing/sections/team-parts';
import { CLOCK_FORMAT } from '@/components/landing/workday/time';
import { useNow } from '@/hooks/use-ticker';
import { useFormat } from '@/lib/format';

const EXPECTED_SECONDS = 32 * 3600;

/** The bar's full width is 40h, so the 32h expected mark sits at 80%; longer weeks fill the bar. */
const BAR_SCALE_SECONDS = 40 * 3600;

/** Thursday of the sample week, the day the expected hours are counted up to. */
const EXPECTED_BY_DAY = new Date(2026, 0, 8);
const PTO_DAY = new Date(2026, 0, 9);

/** The report tabs as named in Chronos; the first is shown as selected. */
const REPORT_TAB_KEYS = [
    'Overview',
    'Today',
    'Activity baseline',
    'Apps & meetings',
    'Manual time',
    'Paid time off',
    'Estimates',
    'Suspicious activity',
] as const;

type Member = {
    readonly initials: string;
    readonly name: string;
    readonly city: string;
    readonly timeZone: string;
    readonly color: string;
    readonly isLive: boolean;
    readonly workedSeconds: number;
    readonly status: 'working' | 'overwork' | 'pto' | 'untracked';
};

const MEMBERS: readonly Member[] = [
    {
        initials: 'AR',
        name: 'Ana Ribeiro',
        city: 'São Paulo',
        timeZone: 'America/Sao_Paulo',
        color: '#5F2087',
        isLive: true,
        workedSeconds: 28 * 3600 + 48 * 60,
        status: 'working',
    },
    {
        initials: 'DM',
        name: 'Diego Morales',
        city: 'Bogotá',
        timeZone: 'America/Bogota',
        color: '#1F7A80',
        isLive: true,
        workedSeconds: 46 * 3600 + 20 * 60,
        status: 'overwork',
    },
    {
        initials: 'MC',
        name: 'Mia Costa',
        city: 'Lisboa',
        timeZone: 'Europe/Lisbon',
        color: '#7A34AD',
        isLive: false,
        workedSeconds: 16 * 3600 + 5 * 60,
        status: 'pto',
    },
    {
        initials: 'JS',
        name: 'Joaquín Soto',
        city: 'Madrid',
        timeZone: 'Europe/Madrid',
        color: '#2A0B6E',
        isLive: false,
        workedSeconds: 0,
        status: 'untracked',
    },
];

const STATUS_TONES: Readonly<Record<Member['status'], TeamTagTone>> = {
    working: 'ok',
    overwork: 'warn',
    pto: 'mute',
    untracked: 'bad',
};

/** Team report illustration: hours against expected hours, with each person's local time. */
export default function TeamReportPanel() {
    const { t } = useTranslation();
    const format = useFormat();
    const now = useNow(30_000);

    const statusLabel = (status: Member['status']) => {
        switch (status) {
            case 'working':
                return t('Working now');
            case 'overwork':
                return t('Overwork signal');
            case 'pto':
                return t('PTO on {{day}}', {
                    day: format.date(PTO_DAY, { weekday: 'long' }),
                });
            case 'untracked':
                return t('No tracking');
        }
    };

    const worked = (seconds: number) =>
        seconds === 0
            ? format.number(0, {
                  style: 'unit',
                  unit: 'hour',
                  unitDisplay: 'narrow',
              })
            : format.duration(seconds);

    return (
        <TeamPanel
            label={t('Illustration of a team report')}
            title={t('Team report')}
            note={t('Example data')}
        >
            <ul
                aria-label={t('Report tabs in Chronos')}
                className="mb-2.5 flex flex-wrap gap-x-4 gap-y-1 text-[13px] font-semibold text-(--lp-ink-3)"
            >
                {REPORT_TAB_KEYS.map((key, position) => (
                    <li
                        key={key}
                        className={
                            position === 0
                                ? 'py-1 text-(--lp-ink) shadow-[inset_0_-2px_0_var(--lp-brand-ink)]'
                                : 'py-1'
                        }
                    >
                        {t(key)}
                    </li>
                ))}
            </ul>

            {MEMBERS.map((member) => (
                <div
                    key={member.name}
                    className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-3.5 border-t border-(--lp-line) py-3 min-[561px]:grid-cols-[minmax(0,1.3fr)_minmax(0,2fr)_136px]"
                >
                    <div className="flex min-w-0 items-center gap-2.5">
                        <span
                            aria-hidden="true"
                            className="relative grid size-[34px] flex-none place-items-center rounded-full text-[13px] font-extrabold text-white"
                            style={{ background: member.color }}
                        >
                            {member.initials}
                            {member.isLive && (
                                <span className="absolute -right-px -bottom-px size-[11px] rounded-full border-2 border-(--lp-surface) bg-(--lp-ok)" />
                            )}
                        </span>
                        <div className="flex min-w-0 flex-col leading-[1.3]">
                            <b className="truncate text-[14.5px]">
                                {member.name}
                            </b>
                            <span className="truncate text-[12.5px] text-(--lp-ink-3)">
                                {t('{{city}}, {{time}}', {
                                    city: member.city,
                                    time:
                                        now === null
                                            ? '--:--'
                                            : format.date(now, {
                                                  ...CLOCK_FORMAT,
                                                  timeZone: member.timeZone,
                                              }),
                                })}
                            </span>
                        </div>
                    </div>

                    <div className="col-span-full row-start-2 flex min-w-0 flex-col gap-[5px] min-[561px]:col-auto min-[561px]:row-auto">
                        <div className="relative h-2.5 rounded-[3px] bg-(--lp-surface-2)">
                            {member.workedSeconds > 0 && (
                                <div
                                    className={
                                        member.status === 'overwork'
                                            ? 'absolute inset-y-0 left-0 rounded-[3px] bg-(--lp-warn)'
                                            : 'absolute inset-y-0 left-0 rounded-[3px] bg-(--lp-fill-a)'
                                    }
                                    style={{
                                        width: `${Math.min(96, (member.workedSeconds / BAR_SCALE_SECONDS) * 100).toFixed(3)}%`,
                                    }}
                                />
                            )}
                            <div
                                className="absolute -inset-y-1 w-0.5 bg-(--lp-ink)"
                                style={{
                                    left: `${((EXPECTED_SECONDS / BAR_SCALE_SECONDS) * 100).toFixed(3)}%`,
                                }}
                            />
                        </div>
                        <span className="lp-mono text-[12.5px] text-(--lp-ink-2)">
                            {t('{{worked}} of {{expected}} so far', {
                                worked: worked(member.workedSeconds),
                                expected: format.duration(
                                    EXPECTED_SECONDS,
                                    'compact',
                                ),
                            })}
                        </span>
                    </div>

                    <TeamTag tone={STATUS_TONES[member.status]}>
                        {statusLabel(member.status)}
                    </TeamTag>
                </div>
            ))}

            <div className="mt-3 flex flex-wrap gap-x-4 gap-y-1.5 text-[12.5px] text-(--lp-ink-3)">
                <span className="inline-flex items-center gap-1.5">
                    <i className="inline-block h-2.5 w-3 rounded-[2px] bg-(--lp-fill-a)" />
                    {t('Worked')}
                </span>
                <span className="inline-flex items-center gap-1.5">
                    <i className="inline-block h-3 w-0.5 bg-(--lp-ink)" />
                    {t('Expected by {{day}}', {
                        day: format.date(EXPECTED_BY_DAY, { weekday: 'long' }),
                    })}
                </span>
            </div>
        </TeamPanel>
    );
}
