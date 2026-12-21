import { Link } from '@inertiajs/react';
import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useRef,
    useState,
} from 'react';
import { useTranslation } from 'react-i18next';
import { scrollToAnchor } from '@/components/landing/nav/scroll-to-anchor';
import type { LandingSectionId } from '@/components/landing/sections/sections';
import { useActiveChapterId } from '@/components/landing/workday/workday-context';
import { cn } from '@/lib/utils';
import { index as docsIndex } from '@/routes/docs/system';

type SectionLink = {
    readonly id: LandingSectionId;
    readonly labelKey: string;
    /** Sections that keep this link highlighted while they are being read. */
    readonly covers: readonly LandingSectionId[];
};

export const SECTION_LINKS: readonly SectionLink[] = [
    { id: 'hour', labelKey: 'How it records', covers: ['hour'] },
    { id: 'seats', labelKey: 'For teams', covers: ['seats', 'team'] },
    { id: 'integrations', labelKey: 'Integrations', covers: ['integrations'] },
    { id: 'source', labelKey: 'Self-hosting', covers: ['trust', 'source'] },
];

const NAV_LINK_CLASSES =
    'relative z-10 rounded-full px-3 py-1.5 text-[15px] whitespace-nowrap font-semibold text-(--lp-hero-ink-2) no-underline transition-colors duration-300 hover:text-(--lp-hero-ink) aria-[current=location]:text-(--lp-hero-ink)';

type IndicatorBox = { left: number; width: number };

/**
 * Section links with a pill that glides to the hovered link, and otherwise rests on the
 * section being read, underlined. Clicking a link scrolls there smoothly.
 */
export default function SectionNav({
    reducedMotion,
}: {
    readonly reducedMotion: boolean;
}) {
    const { t } = useTranslation();
    const activeSectionId = useActiveChapterId();
    const links = useRef(new Map<string, HTMLAnchorElement>());
    const [hoveredId, setHoveredId] = useState<string | null>(null);
    const [box, setBox] = useState<IndicatorBox | null>(null);
    const currentId =
        SECTION_LINKS.find((link) =>
            link.covers.some((id) => id === activeSectionId),
        )?.id ?? null;
    const targetId = hoveredId ?? currentId;

    const measure = useCallback(() => {
        const link = targetId ? links.current.get(targetId) : undefined;

        setBox((previous) => {
            if (
                !link ||
                (previous?.left === link.offsetLeft &&
                    previous.width === link.offsetWidth)
            ) {
                return previous;
            }

            return { left: link.offsetLeft, width: link.offsetWidth };
        });
    }, [targetId]);

    useLayoutEffect(measure, [measure]);

    // Labels change width after a language switch or a font load, and show up from `display: none`
    // when the bar widens, so the indicator re-measures whenever any link resizes.
    useEffect(() => {
        const observer = new ResizeObserver(measure);

        links.current.forEach((link) => observer.observe(link));

        return () => observer.disconnect();
    }, [measure]);

    return (
        <div
            onMouseLeave={() => setHoveredId(null)}
            className="relative hidden items-center gap-1 min-[1280px]:flex"
        >
            <span
                aria-hidden
                className={cn(
                    'pointer-events-none absolute top-1/2 left-0 h-8 -translate-y-1/2 rounded-full bg-(--lp-tray-soft-2) transition-[transform,width,opacity] duration-300 ease-[cubic-bezier(.2,.8,.2,1)] motion-reduce:transition-none',
                    targetId && box ? 'opacity-100' : 'opacity-0',
                )}
                style={{
                    width: box?.width ?? 0,
                    transform: `translateX(${box?.left ?? 0}px)`,
                }}
            />
            {SECTION_LINKS.map((link) => (
                <a
                    key={link.id}
                    ref={(element) => {
                        if (element) {
                            links.current.set(link.id, element);
                        } else {
                            links.current.delete(link.id);
                        }
                    }}
                    href={`#${link.id}`}
                    aria-current={
                        currentId === link.id ? 'location' : undefined
                    }
                    onMouseEnter={() => setHoveredId(link.id)}
                    onFocus={() => setHoveredId(link.id)}
                    onBlur={() => setHoveredId(null)}
                    onClick={(event) => {
                        event.preventDefault();
                        scrollToAnchor(link.id, reducedMotion);
                    }}
                    className={NAV_LINK_CLASSES}
                >
                    {t(link.labelKey)}
                </a>
            ))}
            <Link
                href={docsIndex()}
                onMouseEnter={() => setHoveredId(null)}
                className={NAV_LINK_CLASSES}
            >
                {t('Docs')}
            </Link>
            <span
                aria-hidden
                className={cn(
                    'pointer-events-none absolute -bottom-2 left-0 h-0.5 rounded-full bg-(--lp-live) transition-[transform,width,opacity] duration-500 ease-[cubic-bezier(.2,.8,.2,1)] motion-reduce:transition-none',
                    currentId && !hoveredId && box
                        ? 'opacity-100'
                        : 'opacity-0',
                )}
                style={{
                    width: Math.max(0, (box?.width ?? 0) - 24),
                    transform: `translateX(${(box?.left ?? 0) + 12}px)`,
                }}
            />
        </div>
    );
}
