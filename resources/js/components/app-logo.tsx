import logoDark from '@/images/logo-dark.png';
import logoWhite from '@/images/logo-white.png';
import { cn } from '@/lib/utils';

type Size = 'sm' | 'md' | 'lg';

const badgeSizeClasses: Record<Size, string> = {
    sm: 'size-11',
    md: 'size-[52px]',
    lg: 'size-[106px]',
};

const iconSizeClasses: Record<Size, string> = {
    sm: 'size-7',
    md: 'size-[33px]',
    lg: 'size-[67px]',
};

const textSizeClasses: Record<Size, string> = {
    sm: 'text-xs',
    md: 'text-xl',
    lg: 'text-2xl',
};

type Props = {
    readonly variant: 'colored' | 'white';
    readonly size?: Size;
    readonly className?: string;
};

export default function AppLogo({ variant, size = 'md', className }: Props) {
    const isColored = variant === 'colored';

    return (
        <div className={cn('flex items-center gap-3', className)}>
            <div
                className={cn(
                    'flex shrink-0 items-center justify-center rounded-full',
                    badgeSizeClasses[size],
                    isColored ? 'bg-indigo-800' : 'bg-white',
                )}
            >
                <img
                    src={isColored ? logoWhite : logoDark}
                    alt=""
                    className={iconSizeClasses[size]}
                />
            </div>
            <span
                className={cn(
                    'font-logo font-bold',
                    textSizeClasses[size],
                    isColored ? 'text-slate-900' : 'text-white',
                )}
            >
                Chronos
            </span>
        </div>
    );
}
