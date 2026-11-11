import type { PropsWithChildren } from 'react';
import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';

type Props = PropsWithChildren<{
    scene?: boolean;
}>;

export default function AppLayout({ children, scene }: Readonly<Props>) {
    return <AppLayoutTemplate scene={scene}>{children}</AppLayoutTemplate>;
}
