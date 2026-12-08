import { router, usePage } from '@inertiajs/react';
import { GlobeIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import TimezoneCombobox from '@/components/time/timezone-combobox';
import { describeTimezone } from '@/lib/timezones';
import { cn } from '@/lib/utils';
import timezoneRoute from '@/routes/time/timezone';
import type { Organization } from '@/types';

type Props = {
    readonly organization: string;
    readonly timezone: string;
    readonly readOnly?: boolean;
    readonly className?: string;
};

type SharedProps = {
    organizations: Organization[];
};

export default function TimezoneSelect({
    organization,
    timezone,
    readOnly = false,
    className,
}: Props) {
    const { t } = useTranslation();
    const { organizations } = usePage<SharedProps>().props;
    const organizationTimezone = organizations.find(
        (candidate) => candidate.slug === organization,
    )?.timezone;

    const select = (value: string) => {
        if (value === timezone) {
            return;
        }

        router.put(
            timezoneRoute.update.url({ organization }),
            { timezone: value },
            { preserveScroll: true },
        );
    };

    if (readOnly) {
        return (
            <span
                aria-label={t('Time zone of the member being viewed')}
                className={cn(
                    'select select-sm max-w-64 cursor-not-allowed border-slate-200 bg-slate-50 text-slate-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-400',
                    className,
                )}
            >
                <GlobeIcon className="size-4 shrink-0 text-slate-400" />
                <span className="truncate">{describeTimezone(timezone)}</span>
            </span>
        );
    }

    return (
        <TimezoneCombobox
            value={timezone}
            organizationTimezone={organizationTimezone}
            onValueChange={select}
            className={className}
        />
    );
}
