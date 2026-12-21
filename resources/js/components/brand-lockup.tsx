import chronosMark from '@/images/chronos-mark.png';

/** The Chronos silver mark and wordmark, with the sheen and orbit motion used on the sign-in page. */
export default function BrandLockup() {
    const markMask = `url(${chronosMark}) center / contain no-repeat`;

    return (
        <span
            role="img"
            aria-label="Chronos"
            className="flex items-center gap-3 whitespace-nowrap perspective-[260px]"
        >
            <span
                className="block aspect-[1024/982] w-11 flex-none bg-[linear-gradient(110deg,#C9C9D0_0%,#F7F7F9_20%,#9D9DA7_38%,#E9E9ED_46%,#FFFFFF_50%,#B3B3BC_58%,#EDEDF0_80%,#BDBDC5_100%)] bg-size-[260%_100%] motion-safe:animate-[var(--animate-sheen),var(--animate-orbit)]"
                style={{ mask: markMask, WebkitMask: markMask }}
            />
            <span className="bg-[linear-gradient(160deg,#FFFFFF_0%,#E4E4E9_18%,#9D9DA7_42%,#F6F6F8_56%,#B3B3BC_74%,#EDEDF0_100%)] bg-clip-text text-[26px] leading-none font-extrabold tracking-[-.035em] text-transparent">
                Chronos
            </span>
        </span>
    );
}
