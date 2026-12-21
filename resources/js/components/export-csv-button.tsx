import { CloudDownload, Download } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';

type Props = {
    readonly href: string;
    /** `pill` is the bordered link used on reports and the dashboard; `button` is the outline `Button`. */
    readonly variant?: 'pill' | 'button';
    /** Visible text. Defaults to "Export CSV". */
    readonly label?: string;
    readonly ariaLabel?: string;
};

export default function ExportCsvButton({
    href,
    variant = 'pill',
    label,
    ariaLabel,
}: Props) {
    const { t } = useTranslation();
    const text = label ?? t('Export CSV');

    if (variant === 'button') {
        return (
            <Button asChild variant="outline-neutral" size="sm">
                <a href={href} download aria-label={ariaLabel}>
                    <Download aria-hidden="true" />
                    {text}
                </a>
            </Button>
        );
    }

    return (
        <a
            href={href}
            download
            aria-label={ariaLabel}
            className="inline-flex h-8 shrink-0 items-center gap-1.5 rounded-full border border-input px-3 text-[13px]/[18px] font-semibold text-foreground transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        >
            <CloudDownload className="size-4" aria-hidden="true" />
            {text}
        </a>
    );
}
