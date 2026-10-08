import { ZoomInIcon, ZoomOutIcon } from 'lucide-react';
import { Slider } from '@/components/ui/slider';
import { ZOOM_LEVELS } from '@/lib/screencast-zoom';

type Props = Readonly<{
    level: number;
    onLevelChange: (level: number) => void;
}>;

export default function ZoomControl({ level, onLevelChange }: Props) {
    return (
        <div className="flex items-center gap-2">
            <ZoomOutIcon
                className="size-4 text-slate-400 dark:text-slate-500"
                aria-hidden="true"
            />
            <Slider
                className="w-28"
                value={[level]}
                min={0}
                max={ZOOM_LEVELS.length - 1}
                step={1}
                onValueChange={([value]) => onLevelChange(value)}
                aria-label="Zoom"
            />
            <ZoomInIcon
                className="size-4 text-slate-400 dark:text-slate-500"
                aria-hidden="true"
            />
        </div>
    );
}
