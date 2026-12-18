import type { ReactNode } from 'react';
import type { LandingSectionId } from '@/components/landing/sections/sections';
import { sectionOf } from '@/components/landing/sections/sections';
import { CLOCK_FORMAT, workdayDate } from '@/components/landing/workday/time';
import { useRegisterChapter } from '@/components/landing/workday/workday-context';
import { useFormat } from '@/lib/format';
import { cn } from '@/lib/utils';

type LandingSectionProps = {
    readonly id: LandingSectionId;
    /** Id of the section heading, for `aria-labelledby`. */
    readonly headingId: string;
    readonly className?: string;
    readonly children: ReactNode;
};

/**
 * A page section tied to a time of day: registers with the scroll timeline so the pocket watch
 * follows it. Render `<SectionStamp id={…} />` above the section heading.
 */
export default function LandingSection({
    id,
    headingId,
    className,
    children,
}: LandingSectionProps) {
    const registerRef = useRegisterChapter(id, sectionOf(id).minute);

    return (
        <section
            id={id}
            ref={registerRef}
            aria-labelledby={headingId}
            className={cn('lp-section', className)}
        >
            {children}
        </section>
    );
}

/** The section's time of day ("10:00") with the live accent line. */
export function SectionStamp({
    id,
    className,
}: {
    readonly id: LandingSectionId;
    readonly className?: string;
}) {
    const format = useFormat();

    return (
        <p className={cn('lp-stamp', className)}>
            {format.date(workdayDate(sectionOf(id).minute), CLOCK_FORMAT)}
        </p>
    );
}
