import type { PropsWithChildren } from 'react';
import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';

type Props = PropsWithChildren<{
    fullWidth?: boolean;
}>;

export default function AppLayout({ children, fullWidth }: Readonly<Props>) {
    return (
        <AppLayoutTemplate fullWidth={fullWidth}>{children}</AppLayoutTemplate>
    );
}
