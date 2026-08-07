import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Fragment } from 'react';

import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function Breadcrumbs({
    breadcrumbs,
}: {
    readonly breadcrumbs: BreadcrumbItemType[];
}) {
    if (breadcrumbs.length === 0) {
        return null;
    }

    return (
        <nav aria-label="breadcrumbs">
            <ol className="breadcrumbs flex items-center gap-1 text-sm">
                {breadcrumbs.map((item, index) => {
                    const isLast = index === breadcrumbs.length - 1;

                    return (
                        <Fragment key={item.title}>
                            {index > 0 && (
                                <li className="opacity-40">
                                    <ChevronRight className="h-4 w-4" />
                                </li>
                            )}
                            <li>
                                {isLast ? (
                                    <span className="font-medium text-base-content">
                                        {item.title}
                                    </span>
                                ) : (
                                    <Link
                                        href={item.href}
                                        className="text-base-content/50 hover:text-base-content"
                                    >
                                        {item.title}
                                    </Link>
                                )}
                            </li>
                        </Fragment>
                    );
                })}
            </ol>
        </nav>
    );
}
