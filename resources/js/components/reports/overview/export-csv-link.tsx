import { Download } from 'lucide-react';
import { Button } from '@/components/ui/button';

export default function ExportCsvLink({ href }: { readonly href: string }) {
    return (
        <Button asChild variant="outline-neutral" size="sm">
            <a href={href} download>
                <Download aria-hidden="true" />
                Export CSV
            </a>
        </Button>
    );
}
