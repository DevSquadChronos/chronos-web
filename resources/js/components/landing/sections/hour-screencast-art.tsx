const PALETTES = [
    ['#2A0B6E', '#D4C4EA', '#5F2087'],
    ['#0E172A', '#5CCFD4', '#A77BE0'],
    ['#F1EBF8', '#7A34AD', '#2E9DA3'],
] as const;

const TEXT_LINES = [0, 1, 2, 3, 4, 5, 6, 7, 8] as const;
const SIDEBAR_LINES = [0, 1, 2, 3, 4] as const;

const MEETING_TILES = [
    { x: 6, y: 8, fill: '#2A0B6E', dot: '#D4C4EA' },
    { x: 82, y: 8, fill: '#1A2240', dot: '#5CCFD4' },
    { x: 6, y: 52, fill: '#1A2240', dot: '#A77BE0' },
    { x: 82, y: 52, fill: '#5F2087', dot: '#F1EBF8' },
] as const;

/** A drawn stand-in for the screencast taken at `minute`: a video call during the meeting, an editor otherwise. */
export default function HourScreencastArt({
    minute,
}: {
    readonly minute: number;
}) {
    if (minute >= 30 && minute < 45) {
        return (
            <svg
                viewBox="0 0 160 100"
                width="100%"
                height="100%"
                preserveAspectRatio="none"
                aria-hidden="true"
            >
                <rect width="160" height="100" fill="#0E172A" />
                {MEETING_TILES.map((tile) => (
                    <g key={`${tile.x}-${tile.y}`}>
                        <rect
                            x={tile.x}
                            y={tile.y}
                            width="72"
                            height="40"
                            rx="4"
                            fill={tile.fill}
                        />
                        <circle
                            cx={tile.x + 36}
                            cy={tile.y + 18}
                            r="8"
                            fill={tile.dot}
                        />
                    </g>
                ))}
            </svg>
        );
    }

    const palette = PALETTES[Math.floor(minute / 10) % 3];

    return (
        <svg
            viewBox="0 0 160 100"
            width="100%"
            height="100%"
            preserveAspectRatio="none"
            aria-hidden="true"
        >
            <rect width="160" height="100" fill="#FFFFFF" />
            <rect width="160" height="9" fill="#E4E4E9" />
            <circle cx="6" cy="4.5" r="2" fill="#CC2440" />
            <circle cx="12" cy="4.5" r="2" fill="#E8B04A" />
            <circle cx="18" cy="4.5" r="2" fill="#4FB3B8" />
            <rect y="9" width="36" height="91" fill={palette[0]} />
            {SIDEBAR_LINES.map((line) => (
                <rect
                    key={line}
                    x="6"
                    y={18 + line * 10}
                    width={18 + ((line * 5) % 9)}
                    height="3.4"
                    rx="1.7"
                    fill={palette[1]}
                    opacity="0.8"
                />
            ))}
            {TEXT_LINES.map((line) => (
                <rect
                    key={line}
                    x={44 + (line % 3) * 6}
                    y={(16 + line * 8.6).toFixed(1)}
                    width={40 + ((minute * 7 + line * 13) % 60)}
                    height="3.6"
                    rx="1.8"
                    fill={line % 4 === 0 ? palette[2] : '#9D9DA7'}
                    opacity={line % 4 === 0 ? 1 : 0.55}
                />
            ))}
        </svg>
    );
}
