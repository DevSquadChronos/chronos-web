import { usePage } from '@inertiajs/react';
import type { Organization } from '@/types';

type PageProps = {
    organizations: Organization[];
    currentOrganizationId: number | null;
};

/**
 * The organization the member is currently working in, or undefined when the
 * shared props do not list it.
 */
export function useCurrentOrganization() {
    const { organizations, currentOrganizationId } = usePage<PageProps>().props;

    return organizations.find(
        (candidate) => candidate.id === currentOrganizationId,
    );
}
