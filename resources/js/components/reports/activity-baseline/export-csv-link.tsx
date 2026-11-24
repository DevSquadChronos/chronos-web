import { CloudDownload } from 'lucide-react';
import { useTranslation } from 'react-i18next';

export default function ExportCsvLink({ href }: { readonly href: string }) {
    const { t } = useTranslation();

    return (
        <a
            href={href}
            download
            className="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-full border border-input px-3 text-[13px]/[18px] font-semibold text-foreground transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        >
            <CloudDownload className="size-4" aria-hidden="true" />
            {t('reports.actions.exportCsv')}
        </a>
    );
}
