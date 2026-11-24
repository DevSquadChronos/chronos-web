import { Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AppearanceTabs from '@/components/appearance-tabs';
import Heading from '@/components/heading';
import { Card, CardContent } from '@/components/ui/card';

export default function Appearance() {
    const { t } = useTranslation();

    return (
        <Card className="max-w-3xl">
            <CardContent>
                <Head title={t('settings.appearance.title')} />

                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title={t('settings.appearance.title')}
                        description={t('settings.appearance.description')}
                    />
                    <AppearanceTabs />
                </div>
            </CardContent>
        </Card>
    );
}
