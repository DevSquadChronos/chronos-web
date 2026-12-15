import { Bot, KeyRound, Wrench } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import ChapterFrame from '@/components/landing/chapters/chapter-frame';
import { MCP_EXCHANGE } from '@/components/landing/mocks/data';
import { useInViewOnce } from '@/hooks/use-in-view-once';
import { useReducedMotion } from '@/hooks/use-reduced-motion';
import { useNow, useTicker } from '@/hooks/use-ticker';
import { useFormat } from '@/lib/format';
import { aiAssistants, externalApi } from '@/lib/integrations';
import { cn } from '@/lib/utils';

const CHAPTER_MINUTE = 1260;
const TICK_MS = 30;
const TOOL_CALL_TICK = 15;
const TYPING_START_TICK = 30;
const MASKED_API_KEY = `chr_${'•'.repeat(8)}3f9a`;
const API_KEY_AGE_DAYS = 12;
const DAY_MS = 86_400_000;

const CARD =
    'rounded-[20px] bg-card text-card-foreground shadow-[0_32px_64px_-32px_rgba(20,11,46,.55),0_0_0_1px_rgba(95,32,135,.08)] dark:bg-[rgba(17,26,46,.88)] dark:shadow-[0_32px_64px_-24px_rgba(0,0,0,.6),0_0_0_1px_rgba(212,196,234,.12)]';

const INNER_CARD =
    'rounded-2xl bg-card text-card-foreground shadow-[0_32px_64px_-32px_rgba(20,11,46,.55),0_0_0_1px_rgba(95,32,135,.08)] dark:bg-[rgba(17,26,46,.88)] dark:shadow-[0_32px_64px_-24px_rgba(0,0,0,.6),0_0_0_1px_rgba(212,196,234,.12)]';

function AssistantChat({ active }: { readonly active: boolean }) {
    const { t } = useTranslation();
    const reduced = useReducedMotion();
    const format = useFormat();
    const [ticks, setTicks] = useState(0);

    const answer = t(
        'You logged {{week}} on {{task}} this week, {{today}} of it today.',
        {
            week: format.duration(MCP_EXCHANGE.weekSeconds, 'compact'),
            task: MCP_EXCHANGE.taskKey,
            today: format.duration(MCP_EXCHANGE.todaySeconds, 'compact'),
        },
    );
    const characters = Array.from(answer);
    const typedCount = reduced
        ? characters.length
        : Math.min(characters.length, Math.max(0, ticks - TYPING_START_TICK));
    const isTyping = active && typedCount < characters.length;
    const showToolCall = reduced || ticks >= TOOL_CALL_TICK;

    useTicker(
        () => setTicks((current) => current + 1),
        TICK_MS,
        active && !reduced && typedCount < characters.length,
    );

    return (
        <section className={cn(CARD, 'flex flex-col gap-4 p-5 sm:p-6')}>
            <header className="flex items-center gap-2.5">
                <span
                    aria-hidden="true"
                    className="flex size-8 items-center justify-center rounded-lg bg-brand/10 text-brand"
                >
                    <Bot className="size-4" />
                </span>
                <h4 className="text-sm font-semibold">
                    {t(aiAssistants.nameKey)}
                </h4>
            </header>

            <p className="ml-auto max-w-[85%] rounded-2xl rounded-br-md bg-brand px-4 py-2.5 text-sm text-white">
                {t('How many hours did I log on {{task}} this week?', {
                    task: MCP_EXCHANGE.taskKey,
                })}
            </p>

            <p
                className={cn(
                    'flex w-fit items-center gap-2 rounded-full border border-border bg-muted/60 px-3 py-1 text-xs text-muted-foreground',
                    !showToolCall && 'invisible',
                    showToolCall &&
                        !reduced &&
                        'animate-in duration-300 fade-in slide-in-from-bottom-1',
                )}
            >
                <Wrench aria-hidden="true" className="size-3.5" />
                <span className="font-mono">{MCP_EXCHANGE.tool}</span>
            </p>

            <p className="max-w-[85%] rounded-2xl rounded-bl-md bg-muted px-4 py-2.5 text-sm text-foreground">
                <span className="sr-only">{answer}</span>
                <span aria-hidden="true" className="grid">
                    <span className="invisible col-start-1 row-start-1">
                        {answer}
                    </span>
                    <span className="col-start-1 row-start-1">
                        {characters.slice(0, typedCount).join('')}
                        {isTyping ? (
                            <span className="landing-caret ml-0.5 inline-block h-[1em] w-0.5 bg-current align-[-2px]" />
                        ) : null}
                    </span>
                </span>
            </p>
        </section>
    );
}

function ApiKeyRow() {
    const { t } = useTranslation();
    const format = useFormat();
    const now = useNow(60_000);
    const createdOn =
        now === null
            ? null
            : format.date(now - API_KEY_AGE_DAYS * DAY_MS, {
                  dateStyle: 'medium',
              });

    return (
        <section className={cn(INNER_CARD, 'flex flex-col gap-3 px-5 py-4')}>
            <header className="flex items-start gap-3">
                <span
                    aria-hidden="true"
                    className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-brand/10 text-brand"
                >
                    <KeyRound className="size-4" />
                </span>
                <div className="flex min-w-0 flex-col gap-0.5">
                    <h4 className="text-sm font-semibold">
                        {t(externalApi.nameKey)}
                    </h4>
                    <p className="text-[13px]/[18px] text-pretty text-muted-foreground">
                        {t(externalApi.descriptionKey)}
                    </p>
                </div>
            </header>
            <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-t border-border pt-3 text-[13px]/[18px]">
                <span className="flex min-w-0 items-center gap-2">
                    <span className="font-medium text-muted-foreground">
                        {t('API key')}
                    </span>
                    <code className="truncate rounded-md bg-muted px-2 py-0.5 font-mono text-xs text-foreground">
                        {MASKED_API_KEY}
                    </code>
                </span>
                <span className="flex items-center gap-1.5 text-muted-foreground">
                    <span
                        aria-hidden="true"
                        className="size-1.5 shrink-0 rounded-full bg-emerald-400"
                    />
                    <span>{t('Connected')}</span>
                    {createdOn === null ? null : (
                        <span>
                            {' · '}
                            {t('Created on {{date}}', { date: createdOn })}
                        </span>
                    )}
                </span>
            </div>
        </section>
    );
}

/** Chapter 7, 21:00: an AI assistant answers over MCP, and an organization API key feeds your own systems. */
export default function ChapterAiApi() {
    const [ref, seen] = useInViewOnce<HTMLDivElement>();
    const reduced = useReducedMotion();

    return (
        <ChapterFrame
            id="ch-7"
            minute={CHAPTER_MINUTE}
            eyebrowKey="AI assistants and API"
            titleKey="Ask your AI assistant about your time."
            descriptionKey="Connect Claude, ChatGPT, Cursor or another MCP client to ask about the time you can see in Chronos, or to start, pause and edit your own time. An organization API key lets your own systems read worked hours and idle time, and add time off."
        >
            <div ref={ref} className="flex flex-col gap-4">
                <AssistantChat active={seen || reduced} />
                <ApiKeyRow />
            </div>
        </ChapterFrame>
    );
}
