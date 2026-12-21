import { SectionStamp } from '@/components/landing/sections/landing-section';
import type { LandingSectionId } from '@/components/landing/sections/sections';

type SectionHeaderProps = {
    readonly id: LandingSectionId;
    /** Id of the heading, the same one the section passes to `aria-labelledby`. */
    readonly headingId: string;
    readonly title: string;
    readonly lede: string;
};

/** A section's time stamp and heading, with the lede beside them on wide screens. */
export default function SectionHeader({
    id,
    headingId,
    title,
    lede,
}: SectionHeaderProps) {
    return (
        <div className="mb-[clamp(36px,5vw,56px)] grid items-end gap-x-[clamp(24px,5vw,64px)] gap-y-5 min-[861px]:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
            <div className="min-w-0">
                <SectionStamp id={id} />
                <h2 id={headingId}>{title}</h2>
            </div>
            <p className="lp-lede min-w-0">{lede}</p>
        </div>
    );
}
