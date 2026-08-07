import { Link } from '@inertiajs/react';

type Notification = {
    id: string;
    type: string;
    data: {
        title?: string;
        description?: string;
        details?: Record<string, string>;
        route?: { path: string; action: string };
        color?: string;
        [key: string]: unknown;
    };
    read_at: string | null;
    created_at: string;
};

type Props = {
    readonly notification: Notification;
};

export type { Notification };

export function NotificationItem({ notification }: Props) {
    const { data, read_at, created_at } = notification;
    const isRead = !!read_at;

    return (
        <li className={`flex items-start justify-between hover:bg-base-200 ${isRead ? 'bg-base-100' : 'bg-base-200/50'}`}>
            <div className={`py-2 pr-4 pl-3 border-l-4 w-full ${data.color ?? 'border-primary'}`}>
                {data.title && (
                    <h2
                        className="font-medium text-sm text-base-content"
                        dangerouslySetInnerHTML={{ __html: data.title }}
                    />
                )}
                {data.description && (
                    <div
                        className="truncate text-sm text-base-content/50 w-full"
                        dangerouslySetInnerHTML={{ __html: data.description }}
                    />
                )}
                {data.details && Object.keys(data.details).length > 0 && (
                    <div className="grid grid-cols-2 gap-2 text-sm mt-2">
                        {Object.entries(data.details).map(([label, content]) => (
                            <div key={label}>
                                <div className="text-base-content font-semibold">{label}</div>
                                <div className="text-base-content/60">{content}</div>
                            </div>
                        ))}
                    </div>
                )}
                {data.route && (
                    <div className="mt-2 mb-1">
                        <Link href={data.route.path} className="btn btn-xs btn-outline">
                            {data.route.action}
                        </Link>
                    </div>
                )}
                <time className="text-xs text-base-content/40 mt-1 block">
                    {created_at}
                </time>
            </div>
        </li>
    );
}
