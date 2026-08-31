type StatValueProps = {
    readonly value: string;
    readonly caption?: string;
};

export default function StatValue({ value, caption }: StatValueProps) {
    return (
        <>
            <p className="text-lg font-semibold">{value}</p>
            {caption ? (
                <p className="text-xs text-muted-foreground">{caption}</p>
            ) : null}
        </>
    );
}
