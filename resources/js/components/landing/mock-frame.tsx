import type { ReactNode } from 'react';
import { useEffect, useRef, useState } from 'react';
import { cn } from '@/lib/utils';

type MockFrameProps = {
    /** Width the mock is designed at, in CSS pixels. It is scaled down to fit the box. */
    readonly designWidth: number;
    readonly designHeight: number;
    /** Window chrome: a browser bar, a plain desktop window title bar, or none. */
    readonly chrome?: 'browser' | 'window' | 'none';
    /** Text in the chrome bar (an address or window title). Not translated when it is a URL. */
    readonly chromeLabel?: string;
    /** Accessible description of what the mock shows; the mock itself is hidden from assistive tech. */
    readonly description: string;
    readonly className?: string;
    readonly children: ReactNode;
};

const CHROME_HEIGHT = 36;

/**
 * A product screen rendered at its design size and scaled to fit the available width,
 * so mock-ups keep the product's real proportions at any viewport.
 */
export default function MockFrame({
    designWidth,
    designHeight,
    chrome = 'browser',
    chromeLabel,
    description,
    className,
    children,
}: MockFrameProps) {
    const boxRef = useRef<HTMLDivElement>(null);
    const [scale, setScale] = useState<number | null>(null);
    const chromeHeight = chrome === 'none' ? 0 : CHROME_HEIGHT;

    useEffect(() => {
        const box = boxRef.current;

        if (!box) {
            return;
        }

        const measure = () => setScale(box.clientWidth / designWidth);
        const observer = new ResizeObserver(measure);

        measure();
        observer.observe(box);

        return () => observer.disconnect();
    }, [designWidth]);

    return (
        <figure
            aria-label={description}
            className={cn(
                'overflow-hidden rounded-2xl bg-card shadow-[0_24px_48px_-24px_rgba(20,11,46,.5),0_0_0_1px_rgba(95,32,135,.08)] dark:shadow-[0_24px_48px_-24px_rgba(0,0,0,.7),0_0_0_1px_rgba(212,196,234,.12)]',
                className,
            )}
        >
            {chrome !== 'none' && (
                <div
                    aria-hidden
                    className="flex items-center gap-2 border-b border-border bg-muted/60 px-3"
                    style={{ height: CHROME_HEIGHT }}
                >
                    <span className="size-2.5 rounded-full bg-[#ff5f57]" />
                    <span className="size-2.5 rounded-full bg-[#febc2e]" />
                    <span className="size-2.5 rounded-full bg-[#28c840]" />
                    {chromeLabel && (
                        <span
                            className={cn(
                                'mx-auto truncate text-[11px] text-muted-foreground',
                                chrome === 'browser' &&
                                    'rounded-md bg-background px-3 py-0.5 font-mono',
                            )}
                        >
                            {chromeLabel}
                        </span>
                    )}
                </div>
            )}
            <div
                ref={boxRef}
                aria-hidden
                className="relative w-full overflow-hidden"
                style={{
                    aspectRatio: `${designWidth} / ${designHeight - chromeHeight}`,
                }}
            >
                <div
                    inert
                    className={cn(
                        'absolute top-0 left-0 origin-top-left transition-opacity duration-300',
                        scale === null && 'opacity-0',
                    )}
                    style={{
                        width: designWidth,
                        height: designHeight - chromeHeight,
                        transform: `scale(${scale ?? 1})`,
                    }}
                >
                    {children}
                </div>
            </div>
        </figure>
    );
}
