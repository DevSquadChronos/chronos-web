import type { ReactNode } from 'react';
import { SectionCardHeader } from '@/components/dashboard/section-card';
import { Card, CardContent } from '@/components/ui/card';
import { SECTION_CARD_CLASSES } from '@/lib/dashboard';
import NotAvailableYet from './not-available-yet';

type Props = {
    readonly title: string;
    readonly subtitle?: ReactNode;
};

export default function PlaceholderCard({ title, subtitle }: Props) {
    return (
        <Card className={SECTION_CARD_CLASSES}>
            <SectionCardHeader title={title} subtitle={subtitle} />
            <CardContent className="flex flex-1 flex-col px-0">
                <NotAvailableYet />
            </CardContent>
        </Card>
    );
}
