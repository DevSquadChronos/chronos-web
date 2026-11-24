import { Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import DeleteUser from '@/components/delete-user';
import { Card, CardContent } from '@/components/ui/card';

export default function DangerZone({
    hasPassword,
}: {
    readonly hasPassword: boolean;
}) {
    const { t } = useTranslation();

    return (
        <Card className="max-w-3xl border-danger-200 dark:border-danger-600">
            <CardContent>
                <Head title={t('settings.dangerZone.title')} />

                <h2 className="text-base font-medium text-danger-600 dark:text-danger-300">
                    {t('settings.dangerZone.title')}
                </h2>

                <div className="mt-4">
                    <DeleteUser hasPassword={hasPassword} />
                </div>
            </CardContent>
        </Card>
    );
}
