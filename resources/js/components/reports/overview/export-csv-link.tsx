import { Download } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';

export default function ExportCsvLink({ href }: { readonly href: string }) {
    const { t } = useTranslation();

    return (
        <Button asChild variant="outline-neutral" size="sm">
            <a href={href} download>
                <Download aria-hidden="true" />
                {t('reports.actions.exportCsv')}
            </a>
        </Button>
    );
}
