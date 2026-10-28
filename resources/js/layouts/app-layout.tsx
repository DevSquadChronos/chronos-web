import type { PropsWithChildren } from 'react';
import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';

type Props = PropsWithChildren<{
    fullWidth?: boolean;
    scene?: boolean;
}>;

export default function AppLayout({
    children,
    fullWidth,
    scene,
}: Readonly<Props>) {
    return (
        <AppLayoutTemplate fullWidth={fullWidth} scene={scene}>
            {children}
        </AppLayoutTemplate>
    );
}
