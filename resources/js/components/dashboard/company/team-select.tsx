import { router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Combobox } from '@/components/ui/combobox';
import type { CompanyRole } from '@/types/company-dashboard';

type Props = {
    readonly href: string;
    readonly query: Readonly<Record<string, string>>;
    readonly roles: readonly CompanyRole[];
    readonly value: string | null;
};

export default function TeamSelect({ href, query, roles, value }: Props) {
    const { t } = useTranslation();

    const select = (slug: string | null) => {
        const rest = Object.fromEntries(
            Object.entries(query).filter(([key]) => key !== 'role'),
        );

        router.get(href, slug === null ? rest : { ...rest, role: slug }, {
            preserveScroll: true,
            replace: true,
        });
    };

    return (
        <Combobox
            label={t('dashboard.teamSelect.label')}
            allLabel={t('dashboard.teamSelect.all')}
            value={value}
            groups={[
                {
                    heading: t('dashboard.teamSelect.heading'),
                    options: roles.map((role) => ({
                        value: role.slug,
                        label: role.name,
                    })),
                },
            ]}
            onChange={select}
            size="sm"
            className="w-full @min-[640px]:w-48"
        />
    );
}
