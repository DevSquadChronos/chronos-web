import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { index as alertsIndex } from '@/routes/alerts';
import type { Organization } from '@/types';

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

type Props = {
    readonly title: string;
    readonly alertName: string | null;
};

export default function AlertPlaceholder({ title, alertName }: Props) {
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;

    const organization = organizations.find(
        (candidate) => candidate.id === currentOrganizationId,
    );

    if (organization === undefined) {
        return null;
    }

    return (
        <>
            <Head title={title} />

            <div className="flex flex-col gap-5 pt-7 pr-8 pb-7 pl-5 font-sans">
                <header className="flex min-w-0 flex-col gap-1">
                    <Link
                        href={
                            alertsIndex({ organization: organization.slug }).url
                        }
                        className="mb-2 flex w-fit items-center gap-2 text-[13px]/[18px] font-medium text-brand hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <ArrowLeft className="size-3.5" aria-hidden="true" />
                        Alerts
                    </Link>
                    <h1 className="text-3xl/9 font-extrabold tracking-[-0.025em] text-foreground">
                        {title}
                    </h1>
                    {alertName === null ? null : (
                        <p className="text-sm/5 font-medium text-muted-foreground">
                            {alertName}
                        </p>
                    )}
                </header>

                <div className="flex items-center justify-center rounded-2xl border border-dashed border-border px-6 py-12 text-sm font-medium text-muted-foreground">
                    To be done in DTT-212
                </div>
            </div>
        </>
    );
}

AlertPlaceholder.layout = { fullWidth: true, scene: true };
