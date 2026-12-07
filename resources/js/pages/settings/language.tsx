import { Head } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import Heading from '@/components/heading';
import LanguageSwitcher from '@/components/language-switcher';
import { Card, CardContent } from '@/components/ui/card';

export default function Language() {
    const { t } = useTranslation();

    return (
        <Card className="max-w-3xl">
            <CardContent>
                <Head title={t('Language settings')} />

                <div className="space-y-6">
                    <Heading
                        variant="small"
                        title={t('Language settings')}
                        description={t(
                            'Choose the language used across the portal. The Desktop App uses the same setting.',
                        )}
                    />
                    <LanguageSwitcher />
                </div>
            </CardContent>
        </Card>
    );
}
