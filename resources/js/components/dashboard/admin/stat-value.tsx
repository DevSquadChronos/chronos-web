import { cn } from '@/lib/utils';

type StatValueProps = {
    readonly value: string;
    readonly caption?: string;
    readonly tone?: 'default' | 'inverted';
};

export default function StatValue({
    value,
    caption,
    tone = 'default',
}: StatValueProps) {
    return (
        <div className="flex w-full flex-col items-start">
            <p className="text-2xl font-bold tracking-[-0.6px]">{value}</p>
            {caption ? (
                <p
                    className={cn(
                        'text-xs tracking-[0.3px]',
                        tone === 'inverted'
                            ? 'text-indigo-100'
                            : 'text-slate-400',
                    )}
                >
                    {caption}
                </p>
            ) : null}
        </div>
    );
}
