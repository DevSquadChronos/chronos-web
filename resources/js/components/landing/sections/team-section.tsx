import { useTranslation } from 'react-i18next';
import LandingSection, {
    SectionStamp,
} from '@/components/landing/sections/landing-section';
import {
    TeamPanel,
    TeamRow,
    TeamTag,
} from '@/components/landing/sections/team-parts';
import TeamReportPanel from '@/components/landing/sections/team-report-panel';
import { CLOCK_FORMAT } from '@/components/landing/workday/time';
import { useFormat } from '@/lib/format';

/** When the sample weekly summary went out: a fixed Monday at 07:00, labelled in the active language. */
const SUMMARY_SENT_AT = new Date(2026, 0, 5, 7, 0);

const ALERT_RULES = [
    { id: 'task-hours', labelKey: 'Hours on a task', kind: 'hours', value: 6 },
    {
        id: 'estimate-share',
        labelKey: 'Share of task estimate',
        kind: 'percent',
        value: 0.8,
    },
    {
        id: 'idle-share',
        labelKey: 'Idle share of the day',
        kind: 'percent',
        value: 0.25,
    },
] as const;

const SUMMARY_FLAGS = [
    { name: 'Joaquín Soto', labelKey: 'No tracking', tone: 'bad' },
    { name: 'Mia Costa', labelKey: 'Below target', tone: 'warn' },
    { name: 'Diego Morales', labelKey: 'High manual time', tone: 'warn' },
] as const;

const TIME_OFF_REQUESTS = [
    {
        name: 'Mia Costa',
        day: new Date(2026, 0, 9),
        hours: 8,
        approved: false,
    },
    {
        name: 'Diego Morales',
        day: new Date(2026, 0, 12),
        hours: 8,
        approved: true,
    },
] as const;

/** "The week": team report, alert rules, the Monday summary email and time off, all static illustrations. */
export default function TeamSection() {
    const { t } = useTranslation();
    const format = useFormat();

    return (
        <LandingSection
            id="team"
            headingId="team-h"
            className="bg-(--lp-surface-2)"
        >
            <div className="lp-wrap">
                <div className="mb-[clamp(36px,5vw,56px)] grid items-end gap-x-[clamp(24px,5vw,64px)] gap-y-5 min-[861px]:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
                    <div className="min-w-0">
                        <SectionStamp id="team" />
                        <h2 id="team-h">
                            {t("The week, before Monday's standup.")}
                        </h2>
                    </div>
                    <p className="lp-lede min-w-0">
                        {t(
                            'Hours against expected hours, report tabs for the questions leads ask, and an email every Monday morning naming who needs a check-in.',
                        )}
                    </p>
                </div>

                <div className="grid items-start gap-[clamp(20px,3vw,36px)] min-[1101px]:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
                    <div className="flex min-w-0 flex-col gap-[clamp(20px,3vw,32px)]">
                        <TeamReportPanel />

                        <TeamPanel
                            label={t('Illustration of alert rules')}
                            title={t('Alerts')}
                            note={t('Example rules')}
                        >
                            <ul className="flex flex-col">
                                {ALERT_RULES.map((rule) => (
                                    <TeamRow key={rule.id}>
                                        <span>{t(rule.labelKey)}</span>
                                        <span className="lp-mono text-[13.5px] text-(--lp-brand-ink)">
                                            {t('over {{value}}', {
                                                value:
                                                    rule.kind === 'hours'
                                                        ? format.duration(
                                                              rule.value * 3600,
                                                              'compact',
                                                          )
                                                        : format.number(
                                                              rule.value,
                                                              {
                                                                  style: 'percent',
                                                              },
                                                          ),
                                            })}
                                        </span>
                                    </TeamRow>
                                ))}
                            </ul>
                        </TeamPanel>
                    </div>

                    <div className="flex min-w-0 flex-col gap-[clamp(20px,3vw,32px)]">
                        <TeamPanel
                            label={t(
                                'Illustration of the weekly team summary email',
                            )}
                        >
                            <dl className="mb-3.5 grid grid-cols-[64px_minmax(0,1fr)] gap-x-2.5 gap-y-1 border-b border-(--lp-line) pb-3.5 text-[13px] text-(--lp-ink-3)">
                                <dt>{t('From')}</dt>
                                <dd className="font-bold text-(--lp-ink)">
                                    Chronos
                                </dd>
                                <dt>{t('Sent')}</dt>
                                <dd className="lp-mono">
                                    {format.date(SUMMARY_SENT_AT, {
                                        weekday: 'short',
                                        ...CLOCK_FORMAT,
                                    })}
                                </dd>
                            </dl>
                            <h3 className="mb-1 text-lg leading-[1.6] font-extrabold tracking-[-0.02em]">
                                {t('Weekly team summary')}
                            </h3>
                            <p className="text-sm text-(--lp-ink-3)">
                                {t('Three people need a look from last week.')}
                            </p>
                            <ul className="mt-3.5 flex flex-col gap-2">
                                {SUMMARY_FLAGS.map((flag) => (
                                    <li
                                        key={flag.name}
                                        className="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-2.5 rounded-[10px] bg-(--lp-surface-2) px-3 py-2.5 text-[14.5px]"
                                    >
                                        <span>{flag.name}</span>
                                        <TeamTag tone={flag.tone}>
                                            {t(flag.labelKey)}
                                        </TeamTag>
                                    </li>
                                ))}
                            </ul>
                        </TeamPanel>

                        <TeamPanel
                            label={t('Illustration of a time off request')}
                            title={t('Time off requests')}
                            note={t('Example')}
                        >
                            <ul className="flex flex-col">
                                {TIME_OFF_REQUESTS.map((request) => (
                                    <TeamRow key={request.name}>
                                        <span>
                                            {[
                                                request.name,
                                                format.date(request.day, {
                                                    weekday: 'long',
                                                }),
                                            ].join(', ')}
                                            {', '}
                                            <span className="lp-mono">
                                                {format.duration(
                                                    request.hours * 3600,
                                                    'compact',
                                                )}
                                            </span>
                                        </span>
                                        {request.approved ? (
                                            <TeamTag tone="ok">
                                                {t('Approved', {
                                                    context: 'status',
                                                })}
                                            </TeamTag>
                                        ) : (
                                            <TeamTag tone="mute">
                                                {t('Waiting for approval')}
                                            </TeamTag>
                                        )}
                                    </TeamRow>
                                ))}
                            </ul>
                        </TeamPanel>
                    </div>
                </div>
            </div>
        </LandingSection>
    );
}
