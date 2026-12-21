import { ChronosLockup } from '@/components/chronos-mark';
import { cn } from '@/lib/utils';

export default function AppLogo({
    className,
}: Readonly<{ className?: string }>) {
    return (
        <ChronosLockup
            label="Chronos"
            className={cn(
                'flex items-center gap-2 whitespace-nowrap perspective-[260px]',
                className,
            )}
            markClassName="aspect-[1024/982] w-9 flex-none bg-[linear-gradient(110deg,#C9C9D0_0%,#F7F7F9_20%,#9D9DA7_38%,#E9E9ED_46%,#FFFFFF_50%,#B3B3BC_58%,#EDEDF0_80%,#BDBDC5_100%)] bg-size-[260%_100%] group-data-[collapsible=icon]:w-8 motion-safe:animate-orbit"
            textClassName="bg-[linear-gradient(160deg,#FFFFFF_0%,#E4E4E9_18%,#9D9DA7_42%,#F6F6F8_56%,#B3B3BC_74%,#EDEDF0_100%)] bg-clip-text text-lg/5 font-extrabold tracking-[-0.035em] text-transparent group-data-[collapsible=icon]:hidden"
        />
    );
}
