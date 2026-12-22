import type { ReactNode } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';

type SectionProps = {
    readonly title: string;
    readonly description?: string;
    readonly id?: string;
    readonly className?: string;
    readonly children: ReactNode;
};

export default function SettingsSection({
    title,
    description,
    id,
    className,
    children,
}: SectionProps) {
    return (
        <Card id={id} className={className}>
            <CardContent>
                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title={title}
                        description={description}
                    />

                    {children}
                </div>
            </CardContent>
        </Card>
    );
}

type SaveFooterProps = {
    readonly processing: boolean;
    readonly dataTest?: string;
    readonly type?: 'button' | 'submit' | 'reset';
    /** Already translated button content (for example the label, with a Spinner before it). */
    readonly children: ReactNode;
};

export function SettingsSaveFooter({
    processing,
    dataTest,
    type,
    children,
}: SaveFooterProps) {
    return (
        <div className="flex justify-end">
            <Button type={type} disabled={processing} data-test={dataTest}>
                {children}
            </Button>
        </div>
    );
}
