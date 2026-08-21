import type { PropsWithChildren } from 'react';
import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';

export default function AppLayout({ children }: Readonly<PropsWithChildren>) {
    return <AppLayoutTemplate>{children}</AppLayoutTemplate>;
}
