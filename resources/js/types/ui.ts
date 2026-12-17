import type { ReactNode } from 'react';
import type { BreadcrumbItem } from '@/types/navigation';

export type AppLayoutProps = {
    readonly children: ReactNode;
    readonly breadcrumbs?: BreadcrumbItem[];
};

export type AppVariant = 'header' | 'sidebar';

export type FlashToast = {
    type: 'success' | 'info' | 'warning' | 'error';
    message: string;
    description?: string;
};

export type AuthLayoutProps = {
    readonly children?: ReactNode;
    readonly name?: string;
    readonly title?: string;
    readonly description?: string;
    readonly eyebrow?: string;
};
