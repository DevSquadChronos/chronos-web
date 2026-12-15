import chronosMark from '@/images/chronos-mark.png';
import { cn } from '@/lib/utils';

type BrandLockupProps = {
    /** Wordmark size; the mark scales with it. */
    readonly size?: 'sm' | 'lg';
    readonly className?: string;
};

/** The Chronos silver mark and wordmark, with the sheen and orbit motion used on the sign-in page. */
export default function BrandLockup({
    size = 'lg',
    className,
}: BrandLockupProps) {
    const markMask = `url(${chronosMark}) center / contain no-repeat`;

    return (
        <span
            role="img"
            aria-label="Chronos"
            className={cn(
                'flex items-center whitespace-nowrap perspective-[260px]',
                size === 'lg' ? 'gap-3' : 'gap-2.5',
                className,
            )}
        >
            <span
                className={cn(
                    'block aspect-[1024/982] flex-none bg-[linear-gradient(110deg,#C9C9D0_0%,#F7F7F9_20%,#9D9DA7_38%,#E9E9ED_46%,#FFFFFF_50%,#B3B3BC_58%,#EDEDF0_80%,#BDBDC5_100%)] bg-size-[260%_100%] motion-safe:animate-[var(--animate-sheen),var(--animate-orbit)]',
                    size === 'lg' ? 'w-11' : 'w-8',
                )}
                style={{ mask: markMask, WebkitMask: markMask }}
            />
            <span
                className={cn(
                    'bg-[linear-gradient(160deg,#FFFFFF_0%,#E4E4E9_18%,#9D9DA7_42%,#F6F6F8_56%,#B3B3BC_74%,#EDEDF0_100%)] bg-clip-text leading-none font-extrabold tracking-[-.035em] text-transparent',
                    size === 'lg' ? 'text-[26px]' : 'text-xl',
                )}
            >
                Chronos
            </span>
        </span>
    );
}
