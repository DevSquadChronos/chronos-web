import type { ReactNode } from 'react';
import { useEffect, useRef } from 'react';
import { useTranslation } from 'react-i18next';
import { useTrayTimer } from '@/components/landing/tray/tray-timer-context';

export type TrayCommand = 'toggle' | 'search' | 'recent' | 'close';

/** The ⌘K palette over the tray: play or pause, search, recently timed and close. */
export default function TrayCommandPalette({
    onCommand,
}: {
    readonly onCommand: (command: TrayCommand) => void;
}) {
    const { t } = useTranslation();
    const { running } = useTrayTimer();
    const paletteRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        paletteRef.current?.querySelector('button')?.focus();
    }, []);

    return (
        <div
            ref={paletteRef}
            role="dialog"
            aria-label={t('Command palette')}
            className="lp-tray-palette absolute inset-3 z-[4] flex flex-col gap-2 rounded-xl border border-(--lp-live) p-3"
        >
            <p className="text-[12.5px] text-(--lp-hero-ink-2)">
                {t('Command palette')}
            </p>
            <ul className="m-0 flex list-none flex-col gap-0.5 p-0">
                <li>
                    <PaletteButton onClick={() => onCommand('toggle')}>
                        {running ? t('Pause timer') : t('Resume timer')}
                    </PaletteButton>
                </li>
                <li>
                    <PaletteButton onClick={() => onCommand('search')}>
                        {t('Search tasks')}
                    </PaletteButton>
                </li>
                <li>
                    <PaletteButton onClick={() => onCommand('recent')}>
                        {t('Show recently timed')}
                    </PaletteButton>
                </li>
                <li>
                    <PaletteButton onClick={() => onCommand('close')}>
                        {t('Close')}
                    </PaletteButton>
                </li>
            </ul>
        </div>
    );
}

function PaletteButton({
    onClick,
    children,
}: {
    readonly onClick: () => void;
    readonly children: ReactNode;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            className="lp-live-ctl w-full rounded-lg border-0 bg-transparent p-2.5 text-left font-semibold hover:bg-(--lp-tray-soft) focus-visible:bg-(--lp-tray-soft)"
        >
            {children}
        </button>
    );
}
