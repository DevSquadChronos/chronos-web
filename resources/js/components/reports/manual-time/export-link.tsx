import { CloudDownload } from 'lucide-react';
import { useTranslation } from 'react-i18next';

type Props = {
    readonly href: string;
    readonly label: string;
};

export default function ExportLink({ href, label }: Props) {
    const { t } = useTranslation();

    return (
        <a
            href={href}
            download
            aria-label={label}
            className="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-full border border-input px-3 text-[13px]/[18px] font-semibold text-foreground transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        >
            <CloudDownload className="size-4" aria-hidden="true" />
            {t('reports.actions.exportCsv')}
        </a>
    );
}
