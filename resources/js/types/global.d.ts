import type { Auth } from '@/types/auth';

declare module 'react' {
    // eslint-disable-next-line @typescript-eslint/no-unused-vars
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            can: {
                accessAdmin: boolean;
                organization: {
                    manageOrganization: boolean;
                    manageMembers: boolean;
                    manageRoles: boolean;
                    manageProjects: boolean;
                    manageAlerts: boolean;
                    manageTeamTime: boolean;
                    viewTeamScreencasts: boolean;
                    viewAdminDashboard: boolean;
                    viewTeamDashboard: boolean;
                    viewUserDashboard: boolean;
                    deleteOrganization: boolean;
                    viewCompanyInsights: boolean;
                    updateMonitoring: boolean;
                    viewReports: boolean;
                };
            };
            impersonating: boolean;
            notificationsCount: number;
            sidebarOpen: boolean;
            locale: 'en' | 'pt' | 'es';
            availableLocales: { value: 'en' | 'pt' | 'es'; label: string }[];
            [key: string]: unknown;
        };
    }
}
