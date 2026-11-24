import { ZoomInIcon, ZoomOutIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { ZOOM_LEVELS } from '@/lib/screencast-zoom';

const ZOOM_BUTTON_CLASSES =
    'inline-flex size-8 items-center justify-center rounded-full text-body transition-colors hover:bg-accent hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-40';

type Props = Readonly<{
    level: number;
    onLevelChange: (level: number) => void;
}>;

export default function ZoomControl({ level, onLevelChange }: Props) {
    const { t } = useTranslation();

    return (
        <div className="flex items-center gap-3">
            <button
                type="button"
                aria-label={t('screencasts.zoom.smaller')}
                disabled={level === 0}
                onClick={() => onLevelChange(level - 1)}
                className={ZOOM_BUTTON_CLASSES}
            >
                <ZoomOutIcon className="size-4" aria-hidden="true" />
            </button>
            <button
                type="button"
                aria-label={t('screencasts.zoom.larger')}
                disabled={level === ZOOM_LEVELS.length - 1}
                onClick={() => onLevelChange(level + 1)}
                className={ZOOM_BUTTON_CLASSES}
            >
                <ZoomInIcon className="size-4" aria-hidden="true" />
            </button>
        </div>
    );
}
