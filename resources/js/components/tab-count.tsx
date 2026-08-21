export default function TabCount({ count }: { readonly count: number }) {
    return (
        <span className="ml-1 rounded-full bg-muted-foreground/15 px-1.5 py-0.5 text-xs font-medium tabular-nums">
            {count}
        </span>
    );
}
